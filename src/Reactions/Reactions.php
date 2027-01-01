<?php

namespace Forumwright\Reactions;

use Forumwright\Access\AccessResolver;
use Forumwright\Content\RichText;
use Forumwright\Courses\Courses;
use Forumwright\Forum\PostAccess;
use Forumwright\Models\Post;
use Forumwright\Models\Reply;
use Forumwright\Models\User;
use Forumwright\Networks\Networks;
use Forumwright\Notifications\Notifier;
use Forumwright\Settings\Settings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Vite;
use Illuminate\Foundation\ViteException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * Reactions to posts and replies, or to exact words in them. A member has one on the whole post and one on each piece
 * of text; one a day can be a big one. Upvotes stay apart: they say what's useful and decide the order, these say how
 * it felt. The counts live on the post, so showing them costs no query.
 *
 * @phpstan-type Counts array{n?: array<string, int>, b?: array<string, int>, w?: list<array{0: string, 1: int, 2: array<string, int>, 3: string}>}
 * @phpstan-type Mine array<string, array{0: string, 1: bool}>
 */
final class Reactions
{
    /** Every reaction there is, with its colour. The drawings are resources/reactions/<key>.svg. */
    public const KINDS = [
        'love' => '#ff3b77', 'ha' => '#ffc21f', 'fire' => '#ff6a1a', 'help' => '#f2b600', 'mind' => '#7c4dff',
        'hand' => '#12b886', 'hug' => '#8a9bff', 'snap' => '#e8462f', 'gem' => '#19b5fe', 'corn' => '#ff5a4d',
    ];

    /**
     * The ones that go out as a like to where a post came from, on every network. One that isn't named here stays
     * home: "Ha" and "Watching this" can be about someone's trouble, and a thumbs-down that's added some day must not
     * arrive as a like either.
     */
    public const LIKES = ['love', 'fire', 'help', 'mind', 'hand', 'gem', 'hug', 'snap'];

    public const DEFAULT = ['love', 'ha', 'fire', 'help', 'mind', 'hand', 'hug', 'snap'];

    /** What a tray holds on the narrowest phone. */
    public const MAX_SET = 8;

    /** The longest piece of text someone can react to. */
    public const MAX_WORDS = 300;

    /** Pieces of text one member can react to in one post. */
    private const SPOTS_EACH = 10;

    /** Pieces of text marked in one post: the ones most people reacted to. */
    private const SPOTS_SHOWN = 20;

    /** @var array<string, Mine> "post:12" => spot => [kind, big], for the person looking */
    private array $mine = [];

    public function __construct(
        private readonly Connection $db,
        private readonly Settings $settings,
        private readonly PostAccess $posts,
        private readonly AccessResolver $access,
        private readonly Notifier $notifier,
    ) {}

    /**
     * The address of a reaction's drawing. Null when the site's build doesn't have it (new code beside an older
     * public/build): the page shows without the picture, and the log says so once a day.
     */
    public static function art(string $kind): ?string
    {
        try {
            return app(Vite::class)->asset('resources/reactions/'.$kind.'.svg');
        } catch (ViteException $e) {
            if (Cache::add('fw-drawing-missing', true, now()->addDay())) {
                report($e);
            }

            return null;
        }
    }

    public function on(): bool
    {
        return (bool) $this->settings->get('reactions.on', true);
    }

    public function wordsOn(): bool
    {
        return $this->on() && (bool) $this->settings->get('reactions.words', true);
    }

    public function bigOn(): bool
    {
        return $this->on() && (bool) $this->settings->get('reactions.big', true);
    }

    /** @return list<string> the ones members can pick, in the tray's order */
    public function set(): array
    {
        $saved = array_values(array_intersect((array) $this->settings->get('reactions.set', self::DEFAULT), array_keys(self::KINDS)));

        return $saved === [] ? self::DEFAULT : array_slice($saved, 0, self::MAX_SET);
    }

    /** The one used most in the latest thousand. Null while there are too few to say, or two share first place. */
    public function favorite(): ?string
    {
        $latest = $this->db->table('reactions')->select('kind')->orderByDesc('id')->limit(1000);
        $n = $this->db->query()->fromSub($latest, 'latest')->selectRaw('kind, count(*) as n')->groupBy('kind')->pluck('n', 'kind')
            ->map(fn ($n) => (int) $n)->sortDesc();

        return $n->sum() >= 25 && $n->values()->get(0) > ($n->values()->get(1) ?? 0) ? self::known((string) $n->keys()->first()) : null;
    }

    /** What a plain click on React gives: Fire, or the first one where the site leaves Fire out. */
    public function usual(): string
    {
        $set = $this->set();

        return in_array('fire', $set, true) ? 'fire' : $set[0];
    }

    /** The reaction by that name, if there is one. */
    public static function known(string $kind): ?string
    {
        return isset(self::KINDS[$kind]) ? $kind : null;
    }

    public static function name(string $kind): string
    {
        return __('forumwright::reactions.'.$kind);
    }

    /**
     * React, change it, or (null) take it back. $words: the exact piece of text it's about, and which time it appears.
     *
     * @return bool whether a big one was asked for and today's was already used (it then counts as a normal one)
     */
    public function react(User $user, Post|Reply $subject, ?string $kind, bool $big = false, ?string $words = null, int $nth = 0): bool
    {
        [$type, $post] = $this->open($user, $subject);
        if (! $user->hasVerifiedEmail() || ! $this->access->can($user, 'post.create', $this->posts->place($post, 'post.create'))) {
            throw new AuthorizationException;
        }
        if ($kind !== null && ! in_array($kind, $this->set(), true)) {
            throw ValidationException::withMessages(['kind' => __('forumwright::reactions.gone')]);
        }
        $spot = '';
        if ($words !== null) {
            $words = self::squeeze($words);
            $spot = self::spot($words, $nth);
            if ($kind !== null && (! $this->wordsOn() || $words === '' || mb_strlen($words) > self::MAX_WORDS || $nth < 0 || ! self::holds((string) $subject->body, $words, $nth))) {
                throw ValidationException::withMessages(['words' => __('forumwright::reactions.words_gone')]);
            }
        }
        $big = $big && $spot === '' && $this->bigOn();
        $used = false;
        $new = $this->db->transaction(function () use ($user, $subject, $type, $kind, $big, $words, $nth, $spot, &$used): bool {
            // One at a time per post, so the counts always match the rows; and per member, so a day has one big one.
            // Nothing is read before both locks are held: on MariaDB the first plain read fixes what the rest sees.
            $this->db->table($subject->getTable())->where('id', $subject->id)->lockForUpdate()->value('id');
            if ($big) {
                $this->db->table('users')->where('id', $user->id)->lockForUpdate()->value('id');
                $used = ! $this->bigLeft($user, $type, $subject->id);
            }
            $row = ['subject_type' => $type, 'subject_id' => $subject->id, 'user_id' => $user->id, 'spot' => $spot];
            $old = $this->db->table('reactions')->where($row)->value('id'); // deleting one that isn't there blocks its place in the list
            $had = $old !== null && $this->db->table('reactions')->where('id', $old)->delete() > 0;
            if ($kind !== null) {
                if ($spot !== '' && ! $had && $this->db->table('reactions')->where(array_diff_key($row, ['spot' => 0]))->where('spot', '<>', '')->count() >= self::SPOTS_EACH) {
                    throw ValidationException::withMessages(['words' => __('forumwright::reactions.words_many')]);
                }
                $this->db->table('reactions')->insert($row + ['kind' => $kind, 'big' => $big && ! $used,
                    'words' => $spot === '' ? null : $words, 'nth' => $spot === '' ? 0 : $nth, 'created_at' => now()]);
            }
            $this->recount($subject);

            return $kind !== null && ! $had;
        }, attempts: 3); // two people at the same moment can deadlock; the database picks one to start over
        unset($this->mine[$type.':'.$subject->id]);
        if ($spot === '') {
            app(Networks::class)->reacted($subject); // where it came from it's one plain like
        }
        // Changing one's mind tells nobody twice.
        if ($new) {
            $this->notifier->notify($subject->user_id, 'reaction', $user, $post, $subject instanceof Reply ? $subject->id : null, $kind.($big && ! $used ? '!' : ''));
        }

        return $used;
    }

    /** Whether they still have today's big one (the one on this post doesn't count: it's being replaced). */
    public function bigLeft(User $user, ?string $type = null, ?int $id = null): bool
    {
        return ! $this->db->table('reactions')->where('user_id', $user->id)->where('big', true)->where('created_at', '>=', today())
            ->when($type !== null, fn ($q) => $q->whereNot(fn ($q) => $q->where('subject_type', $type)->where('subject_id', $id)))->exists();
    }

    /**
     * Who reacted, newest first, for whoever can read the post.
     *
     * @return array{people: list<array{name: string, url: ?string, html: string, big: bool, at: ?string, ago: ?string}>, more: int}
     */
    public function who(?User $viewer, Post|Reply $subject, ?string $kind, string $spot, int $limit): array
    {
        [$type] = $this->open($viewer, $subject);
        $q = $this->db->table('reactions')->where(['subject_type' => $type, 'subject_id' => $subject->id, 'spot' => $spot])
            ->when($kind !== null, fn ($q) => $q->where('kind', $kind));
        $total = (clone $q)->count();
        $rows = $q->orderByDesc('big')->orderByDesc('id')->limit($limit)->get(['user_id', 'big', 'created_at']);
        $users = User::query()->whereIn('id', $rows->pluck('user_id'))->get(['id', 'handle', 'display_name', 'avatar_path', 'anonymized_at'])->keyBy('id');
        $people = [];
        foreach ($rows as $r) {
            if (($u = $users->get($r->user_id)) !== null) {
                $at = $r->created_at === null ? null : Carbon::parse($r->created_at);
                $people[] = ['name' => $viewer?->id === $u->id ? __('forumwright::reactions.you') : $u->display_name,
                    'url' => $u->anonymized_at === null ? route('forumwright.profile', $u->handle) : null,
                    'html' => view('forumwright::partials.avatar', ['user' => $u, 'size' => 26])->render(), 'big' => (bool) $r->big,
                    // Up to a week as the site says it everywhere; a date is the page's own to write, in the reader's time zone.
                    'at' => $at?->toIso8601String(), 'ago' => $at?->greaterThan(now()->subWeek()) ? $at->shortAbsoluteDiffForHumans() : null];
            }
        }

        return ['people' => $people, 'more' => max(0, $total - count($people))];
    }

    /**
     * The viewer's own reactions to a page of posts or replies, in one query, and only when some of them have any.
     *
     * @param  iterable<Post|Reply>  $subjects
     */
    public function prime(?User $viewer, iterable $subjects): void
    {
        $ids = [];
        foreach ($subjects as $s) {
            $type = $s instanceof Post ? 'post' : 'reply';
            $this->mine[$type.':'.$s->id] = [];
            if ($viewer !== null && $s->reaction_counts) {
                $ids[$type][] = $s->id;
            }
        }
        foreach ($ids as $type => $of) {
            foreach ($this->db->table('reactions')->where('subject_type', $type)->whereIn('subject_id', $of)->where('user_id', $viewer->id)->get(['subject_id', 'spot', 'kind', 'big']) as $r) {
                $this->mine[$type.':'.$r->subject_id][$r->spot] = [$r->kind, (bool) $r->big];
            }
        }
    }

    /**
     * What the page draws for one post or reply: the counts, the pieces of text, and which are the viewer's.
     *
     * @return array{n: array<string, int>, b: array<string, int>, w: list<array{words: string, nth: int, spot: string, kind: string, n: int, mine: ?string}>, mine: ?string, big: bool}
     */
    public function state(?User $viewer, Post|Reply $subject): array
    {
        $key = ($subject instanceof Post ? 'post' : 'reply').':'.$subject->id;
        if (! isset($this->mine[$key])) {
            $this->prime($viewer, [$subject]);
        }
        $mine = $this->mine[$key];
        /** @var Counts $c */
        $c = $subject->reaction_counts ?? [];
        $words = [];
        foreach ($this->wordsOn() ? $c['w'] ?? [] : [] as [$text, $nth, $kinds, $spot]) {
            $words[] = ['words' => $text, 'nth' => $nth, 'spot' => $spot, 'kind' => (string) array_key_first($kinds), 'n' => array_sum($kinds), 'mine' => $mine[$spot][0] ?? null];
        }

        return ['n' => $c['n'] ?? [], 'b' => $c['b'] ?? [], 'w' => $words, 'mine' => $mine[''][0] ?? null, 'big' => $mine[''][1] ?? false];
    }

    /**
     * What the picker needs to know, once per page.
     *
     * @return array<string, mixed>
     */
    public function picker(bool $member): array
    {
        $t = fn (string $key, array $with = []) => __('forumwright::reactions.'.$key, $with);

        return ['set' => $this->set(), 'usual' => $this->usual(), 'colors' => self::KINDS, 'member' => $member, 'big' => $this->bigOn(), 'words' => $member && $this->wordsOn(),
            'names' => array_combine(array_keys(self::KINDS), array_map(self::name(...), array_keys(self::KINDS))), 'bigUrl' => route('forumwright.react.big'),
            't' => ['react' => $t('react'), 'change' => $t('change', ['name' => '{name}']), 'pick' => $t('pick'), 'count' => $t('count', ['name' => '{name}', 'count' => '{count}']),
                'letGo' => $t('let_go', ['name' => '{name}']), 'bigGone' => $t('big_gone'), 'big' => $t('big'), 'failed' => $t('failed'), 'words' => $t('words_label', ['name' => '{name}', 'count' => '{count}']),
                'moreOne' => trans_choice('forumwright::reactions.more', 1, ['count' => '{count}']), 'more' => trans_choice('forumwright::reactions.more', 2, ['count' => '{count}'])]];
    }

    /** The text changed: reactions to words that are no longer in it go, the rest stay where they are. */
    public function edited(Post|Reply $subject): void
    {
        if (empty($subject->reaction_counts['w'])) {
            return;
        }
        $mine = ['subject_type' => $subject instanceof Post ? 'post' : 'reply', 'subject_id' => $subject->id];
        $this->db->transaction(function () use ($subject, $mine) {
            $this->db->table($subject->getTable())->where('id', $subject->id)->lockForUpdate()->value('id');
            $gone = $this->db->table('reactions')->where($mine)->where('spot', '<>', '')->select(['spot', 'words', 'nth'])->distinct()->get()
                ->reject(fn ($r) => self::holds((string) $subject->body, (string) $r->words, (int) $r->nth))->pluck('spot')->all();
            if ($gone !== []) {
                $this->db->table('reactions')->where($mine)->whereIn('spot', $gone)->delete();
                $this->recount($subject);
            }
        });
    }

    /**
     * Everyone's reactions to these are deleted with them.
     *
     * @param  list<int>  $ids
     */
    public function forget(string $type, array $ids): void
    {
        foreach (array_chunk($ids, 500) as $chunk) {
            $this->db->table('reactions')->where('subject_type', $type)->whereIn('subject_id', $chunk)->delete();
        }
    }

    /** The counts on the post follow its rows. Called with the post's row locked. */
    private function recount(Post|Reply $subject): void
    {
        $rows = $this->db->table('reactions')->where('subject_type', $subject instanceof Post ? 'post' : 'reply')->where('subject_id', $subject->id)
            ->groupBy('spot', 'kind', 'big')->selectRaw('spot, kind, big, count(*) as n, min(words) as words, min(nth) as nth')->get();
        $counts = ['n' => [], 'b' => [], 'w' => []];
        $spots = [];
        foreach ($rows as $r) {
            if ($r->spot === '') {
                $counts['n'][$r->kind] = ($counts['n'][$r->kind] ?? 0) + (int) $r->n;
                if ($r->big) {
                    $counts['b'][$r->kind] = (int) $r->n;
                }
            } else {
                $spots[$r->spot] ??= [(string) $r->words, (int) $r->nth, [], (string) $r->spot];
                $spots[$r->spot][2][$r->kind] = (int) $r->n;
            }
        }
        arsort($counts['n']);
        foreach ($spots as &$s) {
            arsort($s[2]);
        }
        unset($s);
        usort($spots, fn ($a, $b) => array_sum($b[2]) <=> array_sum($a[2]) ?: strcmp($a[3], $b[3]));
        $counts['w'] = array_slice($spots, 0, self::SPOTS_SHOWN);
        $counts = array_filter($counts);
        // Straight to the table: a reaction isn't an edit.
        $this->db->table($subject->getTable())->where('id', $subject->id)
            ->update(['reaction_counts' => $counts === [] ? null : json_encode($counts, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
        $subject->setAttribute('reaction_counts', $counts === [] ? null : $counts)->syncOriginalAttribute('reaction_counts');
    }

    /** @return array{string, Post} */
    private function open(?User $viewer, Post|Reply $subject): array
    {
        $post = $subject instanceof Post ? $subject : $subject->post()->firstOrFail();
        if (! $this->on() || $subject->hidden_at !== null || ! $this->posts->canRead($viewer, $post) || ! app(Courses::class)->threadOpens($viewer, $post)) { // under a lesson: for whoever may open it now
            throw new AuthorizationException;
        }

        return [$subject instanceof Post ? 'post' : 'reply', $post];
    }

    /** Text without any white space: the same words match however the browser and the server break the lines. */
    public static function squeeze(string $text): string
    {
        return (string) preg_replace('/[\s\p{Z}\x{200b}\x{feff}]+/u', '', mb_scrub($text));
    }

    public static function spot(string $squeezed, int $nth): string
    {
        return substr(sha1($squeezed.'|'.$nth), 0, 16);
    }

    private static function holds(string $body, string $squeezed, int $nth): bool
    {
        $text = self::squeeze(RichText::unnumbered(html_entity_decode(strip_tags($body), ENT_QUOTES | ENT_HTML5)));

        return $squeezed !== '' && substr_count($text, $squeezed) > $nth;
    }
}
