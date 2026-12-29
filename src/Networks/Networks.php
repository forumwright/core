<?php

namespace Forumwright\Networks;

use Closure;
use Forumwright\Door\Door;
use Forumwright\Federation\Bluesky;
use Forumwright\Federation\BlueskyStatus;
use Forumwright\Federation\Fed;
use Forumwright\Federation\Likes;
use Forumwright\Federation\SentNotes;
use Forumwright\Forum\PostAccess;
use Forumwright\Forum\TagAccess;
use Forumwright\Models\Post;
use Forumwright\Models\Reply;
use Forumwright\Models\Tag;
use Forumwright\Models\User;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Every other network in one place: which there are, what each allows, where a post would go, and where it went. The
 * fediverse and Bluesky are core's own (Federation); the others come from outlets (Pro). An outlet that fails never
 * stops a post or a page.
 */
final class Networks
{
    /**
     * In the order people see them. "allows": discussions go out, replies come back, answers go out, can start one
     * here (y: yes, l: with limits, p: paid, n: no).
     */
    public const ALL = [
        'discord' => ['name' => 'Discord', 'color' => '#5865f2', 'pro' => true, 'allows' => 'yyyy'],
        'telegram' => ['name' => 'Telegram', 'color' => '#1b83c4', 'pro' => true, 'allows' => 'yyyy'],
        'fediverse' => ['name' => 'Fediverse', 'color' => '#6d28d9', 'pro' => false, 'allows' => 'yyyy'],
        'bluesky' => ['name' => 'Bluesky', 'color' => '#0a66d8', 'pro' => false, 'allows' => 'yyly'],
        'facebook' => ['name' => 'Facebook Page', 'color' => '#1464d2', 'pro' => true, 'allows' => 'ylyl'],
        'instagram' => ['name' => 'Instagram', 'color' => '#c13584', 'pro' => true, 'allows' => 'llyn'],
        'threads' => ['name' => 'Threads', 'color' => '#101010', 'pro' => true, 'allows' => 'ylyl'],
        'x' => ['name' => 'X', 'color' => '#101010', 'pro' => true, 'allows' => 'ppll'],
        'linkedin' => ['name' => 'LinkedIn', 'color' => '#0a5fb0', 'pro' => true, 'allows' => 'ynnn'],
    ];

    /** Which way things go, in words. */
    public const WAYS = ['both' => 'Both ways', 'out' => 'Only out', 'in' => 'Only in'];

    /** In the cache while the scheduler keeps looking at networks within the minute. */
    public const LIVE = 'fw:networks:live';

    /** Where chips and lists put them: the ones people are asked about first. */
    private const ORDER = ['discord', 'telegram', 'facebook', 'instagram', 'threads', 'x', 'linkedin', 'bluesky', 'fediverse'];

    /** @var list<class-string<Outlet>> */
    private array $outlets = [];

    public function __construct(private readonly Container $app) {}

    /** @param class-string<Outlet> $outlet */
    public function add(string $outlet): void
    {
        $this->outlets[] = $outlet;
    }

    /** A worker of its own takes jobs at once here, not the cron line once a minute. */
    public static function hasWorker(): bool
    {
        return ! config('forumwright.cron_queue') && ! in_array(config('queue.connections.'.config('queue.default').'.driver'), ['sync', 'null', 'deferred', 'background', null], true);
    }

    public static function name(string $network): string
    {
        return self::ALL[$network]['name'] ?? ucfirst($network);
    }

    /** @return list<string> connected networks that ask each member first */
    public function asking(): array
    {
        return self::sorted(array_merge([], ...$this->each(fn (Outlet $o) => $o->connected())));
    }

    /** Whether this network has anything to show on a page at all. */
    public function any(): bool
    {
        return $this->app->make(Fed::class)->enabled() || $this->asking() !== [];
    }

    // --- what happened here -------------------------------------------------------------------------------------

    public function posted(Post|Reply $s): void
    {
        if ($this->app->make(Door::class)->closed()) {
            return; // written for the people inside: it doesn't wait for the day the community opens either
        }
        $this->each(fn (Outlet $o) => $o->posted($s));
    }

    public function edited(Post|Reply $s): void
    {
        $this->each(fn (Outlet $o) => $o->edited($s));
    }

    public function removed(Post|Reply $s): void
    {
        $this->each(fn (Outlet $o) => $o->removed($s));
    }

    public function reacted(Post|Reply $s): void
    {
        $this->each(fn (Outlet $o) => $o->reacted($s));
        rescue(fn () => $this->app->make(Likes::class)->reacted($s));
    }

    /** @return list<string> the names of the networks this tag's discussions go to */
    public function connectedTo(Tag $tag): array
    {
        return array_map(self::name(...), $this->sorted(array_merge([], ...$this->each(fn (Outlet $o) => $o->reaches($tag, null)))));
    }

    public function recheck(): void
    {
        $this->each(fn (Outlet $o) => $o->recheck());
    }

    public function stopped(User $user, string $network): void
    {
        $this->each(fn (Outlet $o) => $o->stopped($user, $network));
    }

    /** @return array<string, list<string>> what the owner should know, by network */
    public function troubles(): array
    {
        return array_merge([], ...$this->each(fn (Outlet $o) => $o->troubles()));
    }

    /** @return array<string, string> both, out, in or none, by network (see Outlet) */
    public function directions(): array
    {
        return array_merge([], ...$this->each(fn (Outlet $o) => $o->directions()));
    }

    /** @return array<string, list<array{id: int, tag: string, place: string, way: string}>> */
    public function pairs(): array
    {
        return array_merge([], ...$this->each(fn (Outlet $o) => $o->pairs()));
    }

    /** @param int|null $pair null: all of the network's pairs */
    public function turn(string $network, string $way, ?int $pair): void
    {
        foreach ($this->outlets as $class) { // not each(): the owner is told it's saved, so what fails has to be seen
            $this->app->make($class)->turn($network, $way, $pair);
        }
    }

    /** @return array<string, int> */
    public function out(\DateTimeInterface $since): array
    {
        $n = [];
        foreach ($this->each(fn (Outlet $o) => $o->out($since)) as $got) {
            $n += $got;
        }

        return $n;
    }

    /**
     * Copies of ours that are there now, on every network together, and the names of those they're on.
     *
     * @return array{n: int, on: list<string>}
     */
    public function copies(): array
    {
        $n = $this->out(new \DateTimeImmutable('@0'));
        if ($this->app->make(Fed::class)->enabled()) { // while it's off nothing can be taken back either
            $n['fediverse'] = $this->app->make(SentNotes::class)->count();
            $n['bluesky'] = DB::table('fed_bluesky_posts')->where('own', true)->count() + DB::table('fed_bluesky_answers')->whereNull('taken_at')->count();
        }
        $n = array_filter($n);

        return ['n' => array_sum($n), 'on' => array_map(fn (string $k): string => $k === 'fediverse' ? 'Mastodon' : self::name($k), self::sorted(array_keys($n)))];
    }

    // --- where a post would go ---------------------------------------------------------------------------------

    /**
     * The "Also goes to" choices for a new discussion under this tag, or an answer in this discussion. Nothing for a
     * place a guest can't read: nothing from there goes anywhere.
     *
     * "ask": they haven't said yes to this one, and ticking it does.
     *
     * @return list<array{key: string, name: string, on: bool, ask: bool}>
     */
    public function choices(User $me, ?Tag $tag, ?Post $in = null): array
    {
        $open = $in !== null ? $in->hidden_at === null && $this->app->make(PostAccess::class)->canView(null, $in)
            : $tag !== null && $this->app->make(TagAccess::class)->canView(null, $tag);
        if (! $open) {
            return [];
        }
        $on = [];
        $fed = $this->app->make(Fed::class);
        $asking = array_merge([], ...$this->each(fn (Outlet $o) => $o->reaches($tag, $in)));
        if (in_array('bluesky', $asking, true) && (! $fed->shares($me) || ! Outsiders::approved($me))) {
            $asking = array_diff($asking, ['bluesky']); // they keep to the community altogether, or are too new for it to speak for them
        }
        if ($asking !== []) {
            $said = $this->app->make(Answers::class)->of($me);
            foreach ($asking as $n) {
                $on[$n] = $said[$n] ?? false;
            }
        }
        if ($fed->shares($me)) { // whoever turned it off in their settings isn't offered it here
            $on['fediverse'] = true;
            if ($this->app->make(Bluesky::class)->bridged($me) || ($in === null && $this->app->make(BlueskyStatus::class)->posting())) {
                $on['bluesky'] = true;
            }
        }

        return array_map(fn (string $n) => ['key' => $n, 'name' => self::name($n), 'on' => $on[$n], 'ask' => ! $on[$n]], self::sorted(array_keys($on)));
    }

    /**
     * What the form sent back, as the post keeps it: the networks that were offered and left off.
     *
     * @param  array<mixed>  $offered
     * @param  array<mixed>  $chosen
     * @return list<string>
     */
    public static function leftOff(array $offered, array $chosen): array
    {
        return array_values(array_diff(array_intersect(array_keys(self::ALL), array_filter($offered, 'is_string')), array_filter($chosen, 'is_string')));
    }

    /**
     * Posting with a network ticked that they never said yes to is the yes. What was offered and left off stays off
     * this one post.
     *
     * @param  array<mixed>  $offered
     * @param  array<mixed>  $chosen
     * @return list<string> networks this post is kept from
     */
    public function decided(User $me, array $offered, array $chosen, bool $answering = false): array
    {
        // On Bluesky only an answer goes out in their name through the community; everything else there needs no yes.
        $asks = $answering && ! $this->app->make(Bluesky::class)->bridged($me) ? $this->asking() : array_diff($this->asking(), ['bluesky']);
        $new = array_values(array_intersect($asks, array_filter($offered, 'is_string'), array_filter($chosen, 'is_string')));
        if ($new !== []) {
            $answers = $this->app->make(Answers::class);
            $new = array_values(array_filter($new, fn (string $n) => ! $answers->shares($me, $n)));
            $answers->save($me, $new, true);
        }

        return self::leftOff($offered, $chosen);
    }

    /** @param list<string> $networks */
    public static function pack(array $networks): ?string
    {
        $networks = array_values(array_intersect(array_keys(self::ALL), $networks));

        return $networks === [] ? null : ','.implode(',', $networks).',';
    }

    // --- where it went ----------------------------------------------------------------------------------------

    /**
     * What a discussion's page shows about other networks. The same few queries however many replies there are, and
     * none at all while nothing is connected.
     *
     * @param  iterable<Reply>  $replies  the ones on this page
     * @return array{on: list<array{key: string, name: string, replies: int, url: ?string}>, sent: array<int, list<string>>, from: list<string>, started: array{key: string, name: string, url: ?string, place: ?string}|null}
     */
    public function around(Post $post, iterable $replies): array
    {
        $none = ['on' => [], 'sent' => [], 'from' => [], 'started' => null];
        if (! $this->any()) {
            return $none;
        }
        $ids = [];
        foreach ($replies as $r) {
            if ($r->via === null && $r->hidden_at === null) {
                $ids[] = (int) $r->id;
            }
        }
        $came = $post->replies_count === 0 ? collect() : DB::table('replies')->where('post_id', $post->id)->whereNotNull('via')->whereNull('hidden_at')
            ->groupBy('via')->selectRaw('via, count(*) as n')->pluck('n', 'via')->map(fn ($n) => (int) $n);
        $there = $sent = [];
        foreach ($this->each(fn (Outlet $o) => $o->sent($post, $ids)) as $got) {
            $there += $got['post'];
            foreach ($got['replies'] as $id => $on) {
                $sent[$id] = [...$sent[$id] ?? [], ...$on];
            }
        }
        if ($this->app->make(Fed::class)->enabled()) {
            $this->federated($post, $ids, $there, $sent);
        }
        foreach ($came->keys() as $n) {
            $there[$n] ??= ['url' => null, 'place' => null, 'started' => false];
        }
        $started = null;
        if ($post->via !== null) {
            $started = ['key' => $post->via, 'name' => self::name($post->via), 'url' => $there[$post->via]['url'] ?? null, 'place' => $there[$post->via]['place'] ?? null];
        }

        return [
            'on' => array_map(fn (string $n) => ['key' => $n, 'name' => self::name($n), 'replies' => $came[$n] ?? 0, 'url' => $there[$n]['url']], self::sorted(array_keys($there))),
            'sent' => array_map(self::sorted(...), $sent),
            'from' => self::sorted($came->keys()->all()),
            'started' => $started,
        ];
    }

    /**
     * @param  list<int>  $ids
     * @param  array<string, array{url: ?string, place: ?string, started: bool}>  $there
     * @param  array<int, list<string>>  $sent
     */
    private function federated(Post $post, array $ids, array &$there, array &$sent): void
    {
        if ($post->via === 'fediverse' || $post->via === 'bluesky') {
            $there[$post->via] = ['url' => self::page((string) $post->fed_object), 'place' => null, 'started' => true];
        }
        $rows = DB::table('fed_notes')->leftJoin('users', 'users.id', '=', 'fed_notes.author_id')->whereNull('fed_notes.taken_at')
            ->where(fn ($q) => $q->where(fn ($q) => $q->where('fed_notes.type', 'p')->where('fed_notes.note_id', $post->id))
                ->when($ids !== [], fn ($q) => $q->orWhere(fn ($q) => $q->where('fed_notes.type', 'r')->whereIn('fed_notes.note_id', $ids))))
            ->get(['fed_notes.type', 'fed_notes.note_id', 'users.fed_bluesky_at']);
        foreach ($rows as $r) {
            if ($r->type === 'r') {
                $sent[(int) $r->note_id] = [...$sent[(int) $r->note_id] ?? [], 'fediverse', ...($r->fed_bluesky_at !== null ? ['bluesky'] : [])];

                continue;
            }
            $there['fediverse'] ??= ['url' => null, 'place' => null, 'started' => false];
            if ($r->fed_bluesky_at !== null || $this->app->make(BlueskyStatus::class)->posting()) {
                $there['bluesky'] ??= ['url' => null, 'place' => null, 'started' => false];
            }
        }
    }

    /** Where people read a note from there: its own address, or on Bluesky the post the bridge made it from. */
    private static function page(string $note): ?string
    {
        if (preg_match('~at://(did:[a-z0-9:._-]+)/app\.bsky\.feed\.post/([a-z0-9]+)$~i', $note, $m)) {
            return 'https://bsky.app/profile/'.$m[1].'/post/'.$m[2];
        }

        return str_starts_with($note, 'https://') ? $note : null;
    }

    /**
     * "Discord, Telegram and the fediverse".
     *
     * @param  list<string>  $networks
     */
    public static function sentence(array $networks): string
    {
        $names = array_map(fn (string $n) => $n === 'fediverse' ? __('forumwright::networks.the_fediverse') : self::name($n), $networks);
        $last = array_pop($names);

        return $names === [] ? (string) $last : __('forumwright::networks.and', ['list' => implode(', ', $names), 'last' => $last]);
    }

    /** The mark of a network, white on its colour. */
    public static function mark(string $network): string
    {
        static $marks = [];

        return isset(self::ALL[$network]) ? $marks[$network] ??= (string) file_get_contents(__DIR__.'/../../resources/networks/'.$network.'.svg') : '';
    }

    /**
     * @param  array<string>  $networks
     * @return list<string>
     */
    public static function sorted(array $networks): array
    {
        return array_values(array_intersect(self::ORDER, $networks));
    }

    /**
     * @template T
     *
     * @param  Closure(Outlet): T  $do
     * @return list<T>
     */
    private function each(Closure $do): array
    {
        $out = [];
        foreach ($this->outlets as $class) {
            try {
                $out[] = $do($this->app->make($class));
            } catch (Throwable $e) {
                report($e); // a network's trouble is never the member's
            }
        }

        return $out;
    }
}
