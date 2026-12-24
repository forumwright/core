<?php

namespace Forumwright\Helper;

use Forumwright\Content\RichText;
use Forumwright\Forum\PostAccess;
use Forumwright\Knowledge\Articles;
use Forumwright\Models\HelperLook;
use Forumwright\Models\Post;
use Forumwright\Models\Reply;
use Forumwright\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use stdClass;

/**
 * What a discussion's page shows of the helper: its own posts with where they come from, what staff have to decide, and
 * the card beside it. Without a helper account no query at all; a guest costs none unless one of its posts is on the page.
 *
 * @phpstan-type Source array{n: int, title: string, heading: string, url: string}
 * @phpstan-type Row array{kind: string, sources: list<Source>, said: string|null, solved: bool, asker: bool, buttons: bool, again: bool}
 */
final class Shown
{
    /** A number like [2] in its text, outside code: the source it's from. */
    private const NUMBER = '~<(pre|code)\b.*?</\1>(*SKIP)(*FAIL)|(?:&nbsp;|\s)+\x{2060}?\[(\d{1,2})\]~su';

    public function __construct(private readonly Connection $db, private readonly Setup $setup, private readonly PostAccess $access, private readonly Articles $articles) {}

    /** Whether an answer may come in here. From the settings alone: the page of a guest asks this too. */
    public function answers(Post $post): bool
    {
        return $this->setup->on() && $this->setup->answersIn($post->main_tag_id) && $post->hidden_at === null;
    }

    /**
     * @param  iterable<Reply>  $replies  the ones on this page
     * @return array{name: string, user: User|null, id: int, here: bool, card: array{title: string, text: string, link: string|null, switch: bool|null}|null, rows: array<int, Row>, waiting: list<array{look: HelperLook, row: Row}>, needs: array<string, mixed>|null, handle: string|null}|null
     */
    public function on(Post $post, ?User $viewer, bool $staff, iterable $replies, bool $page = true): ?array
    {
        $id = $this->setup->userId();
        if ($id === null) {
            return null;
        }
        $own = collect($replies)->where('user_id', $id);
        $here = $this->answers($post);
        if ($own->isEmpty() && ($viewer === null || ! ($here || $staff))) {
            return null;
        }
        // One query for its account and how things stand here; a guest has the account from its post.
        $now = $viewer === null ? null : $this->db->table('users')->where('id', $id)->select(['id', 'handle', 'suspended_at'])
            ->selectSub($this->db->table('helper_quiet')->where('post_id', $post->id)->selectRaw('count(*)'), 'quiet')
            ->selectSub($this->db->table('helper_looks')->where('post_id', $post->id)->whereIn('did', [HelperLook::WAITING, HelperLook::PERSON])->selectRaw('count(*)'), 'open')
            ->addSelect(['display_name', 'avatar_path', 'anonymized_at'])->first();
        $user = $now === null ? $own->first()?->author : (new User)->forceFill(['id' => $id, 'handle' => $now->handle, 'display_name' => $now->display_name, 'avatar_path' => $now->avatar_path]);
        $here = $here && ($now === null || ($now->suspended_at === null && $now->anonymized_at === null));
        $looks = $page && (int) ($now->open ?? 0) > 0
            ? HelperLook::query()->where('post_id', $post->id)->whereIn('did', [HelperLook::WAITING, HelperLook::PERSON])->with(['reply:id,user_id', 'reply.author:id,display_name'])->orderBy('id')->get() : collect();
        $asked = $looks->where('did', HelperLook::PERSON)->reject(fn (HelperLook $l): bool => $l->note['back'] ?? false)->last();
        $waiting = $staff ? $looks->where('did', HelperLook::WAITING)->filter(fn (HelperLook $l): bool => $l->answer !== null)->values() : collect();
        $open = $post->solved_reply_id === null && $post->locked_at === null && $post->hidden_at === null;
        $needs = $staff && $open && $asked !== null && $asked->handled_by === null ? $asked : null;

        $rows = $own->isEmpty() ? collect() : $this->db->table('helper_replies')->whereIn('helper_replies.reply_id', $own->pluck('id')->all())
            ->leftJoin('replies as asked', 'asked.id', '=', 'helper_replies.to_reply_id')
            ->when($viewer !== null, fn ($q) => $q->leftJoin('helper_feedback', fn ($j) => $j->on('helper_feedback.reply_id', '=', 'helper_replies.reply_id')->where('helper_feedback.user_id', $viewer?->id))->addSelect('helper_feedback.said'))
            ->addSelect(['helper_replies.reply_id', 'helper_replies.kind', 'helper_replies.to_reply_id', 'asked.user_id as asker'])->get()->keyBy('reply_id');
        $sources = $rows->isEmpty() ? collect() : $this->db->table('helper_sources')->whereIn('reply_id', $rows->keys()->all())->orderBy('number')->get(['reply_id', 'number', 'source_type', 'source_id', 'anchor', 'heading'])->groupBy('reply_id');
        $named = $this->named($viewer, collect($sources->flatten(1)->map(fn (stdClass $s): string => $s->source_type.':'.$s->source_id)->all())
            ->merge($waiting->flatMap(fn (HelperLook $l): array => array_map(fn (array $s): string => $s['type'].':'.$s['id'], $l->answer['sources'] ?? [])))
            ->merge(array_map(fn (array $s): string => $s['type'].':'.$s['id'], $needs->note['checked'] ?? [])));
        $source = fn (int $n, string $type, int $of, ?string $anchor, ?string $heading): ?array => ($at = $named[$type.':'.$of] ?? null) === null ? null
            : ['n' => $n, 'title' => $at['title'], 'heading' => (string) $heading === $at['title'] ? '' : (string) $heading, 'url' => $at['url'].($type === Passage::ARTICLE && $anchor !== null ? '#'.$anchor : '')];
        $last = (int) $rows->keys()->max();
        $out = [];
        foreach ($own as $reply) {
            $row = $rows->get($reply->id);
            $asker = $viewer !== null && in_array($viewer->id, [$post->user_id, (int) ($row->asker ?? 0)], true);
            $out[$reply->id] = [
                'kind' => (string) ($row->kind ?? 'answer'), 'said' => $row->said ?? null, 'solved' => $post->solved_reply_id === $reply->id, 'asker' => $asker,
                'sources' => array_values(array_filter(array_map(fn (stdClass $s): ?array => $source((int) $s->number, $s->source_type, (int) $s->source_id, $s->anchor, $s->heading), $sources->get($reply->id, collect())->all()))),
                'buttons' => $row !== null && $row->kind === 'answer' && $viewer !== null && $viewer->hasVerifiedEmail() && $reply->hidden_at === null && ($open || $row->said !== null),
                'again' => $here && $reply->id === $last && (int) ($now->quiet ?? 0) === 0 && $asked === null,
            ];
        }

        return [
            'name' => $this->setup->name(), 'user' => $user, 'id' => $id, 'here' => $here, 'handle' => $user?->handle, 'rows' => $out,
            'card' => $page && $viewer !== null && $here ? $this->card($post, $viewer, $staff, $open, (int) $now->quiet > 0, $asked) : null,
            'waiting' => array_values($waiting->map(fn (HelperLook $l): array => ['look' => $l, 'row' => ['kind' => (string) ($l->answer['kind'] ?? 'answer'), 'said' => null, 'solved' => false, 'asker' => false, 'buttons' => false, 'again' => false,
                'sources' => array_values(array_filter(array_map(fn (array $s): ?array => $source($s['n'], $s['type'], $s['id'], $s['anchor'], $s['heading']), $l->answer['sources'] ?? [])))]])->all()),
            'needs' => $needs === null ? null : $this->needs($needs, $post, $named),
        ];
    }

    /**
     * Its text, with the numbers as links to the sources under it. A number without a source goes.
     *
     * @param  list<Source>  $sources
     */
    public static function body(string $html, int $reply, array $sources, bool $plain = false): HtmlString
    {
        $known = array_column($sources, null, 'n');
        $html = (string) preg_replace_callback(self::NUMBER, function (array $m) use ($known, $reply, $plain): string {
            $s = $plain ? null : $known[(int) $m[2]] ?? null;

            return $s === null ? '' : "\u{00A0}".'<a class="fwh-n" href="#s'.$reply.'-'.$s['n'].'" aria-label="'.e(__('forumwright::helper.source', ['number' => $s['n']])).'">'.$s['n'].'</a>';
        }, $html);

        return RichText::render($html);
    }

    /**
     * Whether they wrote to it here although AI may not read them: then only they see that it didn't.
     *
     * @param  array<string, mixed>|null  $helper  from on()
     */
    public static function unread(?array $helper, ?User $viewer, Post|Reply $words): bool
    {
        return $helper !== null && $helper['here'] && $viewer !== null && ! $viewer->ai_posts && $words->user_id === $viewer->id && $words->hidden_at === null
            && preg_match('~@'.preg_quote((string) $helper['handle'], '~').'\b~i', strip_tags(str_replace('<', ' <', (string) $words->body))) === 1;
    }

    /** @return array{title: string, text: string, link: string|null, switch: bool|null}|null */
    private function card(Post $post, User $viewer, bool $staff, bool $open, bool $quiet, ?HelperLook $asked): ?array
    {
        $t = fn (string $key, array $with = []): string => (string) __('forumwright::helper.'.$key, ['helper' => $this->setup->name()] + $with);
        if ($staff) {
            $by = $asked?->handled_by === null ? null : (string) User::query()->whereKey($asked->handled_by)->value('display_name');

            return ['link' => null, 'switch' => ! $quiet && $asked === null, 'title' => $t($quiet || $asked !== null ? 'quiet_here' : 'answers_here'), 'text' => match (true) {
                $quiet => $t('staff_quiet'),
                $asked === null => $t($this->setup->get('mode') === Setup::POST ? 'staff_post' : 'staff_approve'),
                $by === null => $t('staff_asked'),
                default => $asked->handled_by === $viewer->id ? $t('staff_you', ['name' => $this->who($asked, $post)]) : $t('staff_other', ['staff' => $by]),
            }];
        }
        if ($quiet || ! $open) {
            return null;
        }

        return match (true) {
            ! $viewer->ai_posts => ['title' => $t('answers_here'), 'text' => $t('kept_out'), 'link' => $t('change_that'), 'switch' => null],
            $asked !== null => ['title' => $t('asked_a_person'), 'text' => $t('leaves_it'), 'link' => null, 'switch' => null],
            default => ['title' => $t('answers_here'), 'text' => $t('about', ['place' => (string) $post->tags->firstWhere('id', $post->main_tag_id)?->name]), 'link' => $t('keep_out'), 'switch' => null],
        };
    }

    private function who(HelperLook $look, Post $post): string
    {
        $name = ($look->reply_id === null ? $post->author : $look->reply?->author)?->firstName();

        return $name === null || $name === '' ? (string) __('forumwright::helper.someone') : $name;
    }

    /**
     * @param  array<string, array{title: string, url: string}>  $named
     * @return array{look: HelperLook, title: string, why: string, problem: string, missing: string, guides: list<array{title: string, url: string}>, talks: int}
     */
    private function needs(HelperLook $look, Post $post, array $named): array
    {
        $why = in_array($look->why, ['member_asked', 'twice', 'often', 'nothing_found', 'source_gone'], true) ? $look->why : 'unsure';
        $checked = $look->note['checked'] ?? [];

        return [
            'look' => $look, 'title' => (string) __('forumwright::helper.needs', ['name' => $this->who($look, $post)]), 'why' => (string) __('forumwright::helper.needs_'.$why, ['helper' => $this->setup->name()]),
            'problem' => (string) ($look->note['problem'] ?? ''), 'missing' => (string) ($look->note['missing'] ?? ''),
            'guides' => array_values(array_filter(array_map(fn (array $s): ?array => $s['type'] === Passage::ARTICLE ? $named['article:'.$s['id']] ?? null : null, $checked))),
            'talks' => count(array_filter($checked, fn (array $s): bool => $s['type'] !== Passage::ARTICLE)),
        ];
    }

    /**
     * The title and address of each one this viewer may open, as they are now. The others don't show.
     *
     * @param  Collection<int, covariant string>  $sources  "article:3", "reply:12"
     * @return array<string, array{title: string, url: string}>
     */
    private function named(?User $viewer, Collection $sources): array
    {
        $of = fn (string $type): array => array_values(array_unique(array_map(fn (string $s): int => (int) substr($s, strlen($type) + 1), array_filter($sources->all(), fn (string $s): bool => str_starts_with($s, $type.':')))));
        $out = [];
        foreach (($ids = $of(Passage::ARTICLE)) === [] ? [] : $this->articles->readable($viewer)->whereIn('id', $ids)->get(['id', 'title']) as $a) {
            $out['article:'.$a->id] = ['title' => $a->title, 'url' => $a->url()];
        }
        $rows = ($ids = $of(Passage::REPLY)) === [] ? collect() : Reply::query()->whereIn('id', $ids)->whereNull('hidden_at')->pluck('post_id', 'id');
        $posts = $rows->isEmpty() ? collect() : $this->access->known($viewer, array_values($rows->unique()->all()))->whereNull('hidden_at');
        foreach ($rows as $reply => $post) {
            if (($p = $posts->get($post)) !== null) {
                $out['reply:'.$reply] = ['title' => $p->title, 'url' => $p->url().'?reply='.$reply.'#r'.$reply];
            }
        }

        return $out;
    }
}
