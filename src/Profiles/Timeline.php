<?php

namespace Forumwright\Profiles;

use Forumwright\Content\RichText;
use Forumwright\Forum\TagAccess;
use Forumwright\Forum\Visible;
use Forumwright\Groups\GroupAccess;
use Forumwright\Members\Mutes;
use Forumwright\Models\Group;
use Forumwright\Models\GroupMember;
use Forumwright\Models\Post;
use Forumwright\Models\Reply;
use Forumwright\Models\Tag;
use Forumwright\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * What a member has been doing, on their profile: discussions, replies, group posts and groups joined, newest first.
 * Only what the person looking could open themselves (Visible decides, as for the feed and search): nothing hidden,
 * waiting for a moderator, or from a private group, members-only tag or course they aren't in, whoever wrote it.
 */
final class Timeline
{
    public const SHOWS = ['all', 'discussions', 'replies', 'groups'];

    private const PER_PAGE = 15;

    /** How many of their latest replies are looked through for groups they're no longer in. */
    private const LOOK_BACK = 500;

    /** Two things from the same second: this order decides, so paging never skips or repeats one. */
    private const RANK = ['joined' => 1, 'post' => 2, 'reply' => 3];

    public function __construct(private readonly Visible $visible, private readonly GroupAccess $groups, private readonly TagAccess $tags, private readonly Mutes $mutes) {}

    /** @return array{items: list<array<string, mixed>>, next: string|null} */
    public function for(User $user, ?User $viewer, string $show = 'all', ?string $before = null): array
    {
        $from = $before !== null && preg_match('/^(\d{1,11})-(joined|post|reply)-(\d{1,18})$/', $before, $m) ? [Carbon::createFromTimestamp((int) $m[1]), $m[2], (int) $m[3]] : null;
        // Only the groups they were active in need looking at, however many the community has. For replies, the ones
        // behind this page's stretch of them: someone with 50,000 replies costs no more than someone with 500.
        $lately = Reply::query()->where('user_id', $user->id)->when($from !== null, fn ($q) => $q->where('created_at', '<=', $from[0] ?? now()))
            ->orderByDesc('created_at')->limit(self::LOOK_BACK)->pluck('post_id');
        $many = $lately->count() === self::LOOK_BACK;
        $lately = $lately->unique()->values()->all();
        $in = Post::query()->select('group_id')->distinct()->where('user_id', $user->id)->whereNotNull('group_id')->toBase()
            ->union(Post::query()->select('group_id')->whereNotNull('group_id')->whereIn('id', $lately)->toBase())
            ->union(GroupMember::query()->select('group_id')->where('user_id', $user->id)->where('state', 'active')->toBase())
            ->pluck('group_id')->map(fn ($id) => (int) $id)->all();
        // Their own page, opened on purpose: mutes don't empty it (muted words still fold).
        $seen = $this->visible->for($viewer, $in, mutes: false);

        $found = collect();
        if ($show !== 'replies') {
            $posts = (clone $seen['posts'])->where('user_id', $user->id)
                ->when($show === 'discussions', fn ($q) => $q->whereNull('group_id'))->when($show === 'groups', fn ($q) => $q->whereNotNull('group_id'))
                ->with(['images', 'tags', 'prefix']);
            $found = $found->merge($this->page($posts, 'post', $from));
        }
        if (in_array($show, ['all', 'replies'], true)) {
            $replies = fn ($in) => $this->page(Reply::query()->where('user_id', $user->id)->whereNull('hidden_at')->whereIn('post_id', $in)->with(['post.tags']), 'reply', $from);
            // Nearly always within the latest ones; only when those don't fill the page, all of them.
            $page = $replies((clone $seen['posts'])->whereKey($lately)->pluck('posts.id')->all());
            if (count($page) <= self::PER_PAGE && $many) {
                $page = $replies((clone $seen['posts'])->select('posts.id')->toBase());
            }
            $found = $found->merge($page);
        }
        if (in_array($show, ['all', 'groups'], true)) {
            $joined = GroupMember::query()->where('user_id', $user->id)->where('state', 'active')->whereNotNull('created_at')->whereIn('group_id', $seen['groups']->keys()->all());
            $found = $found->merge($this->page($joined, 'joined', $from));
        }
        $found = $found->sortByDesc(fn (array $r) => [$r['at'], self::RANK[$r['kind']], $r['id']])->values();
        $page = $found->take(self::PER_PAGE);
        $last = $page->last();

        return [
            'items' => $page->map(fn (array $r) => $this->item($r, $user, $viewer, $seen['groups'], $seen['tags']))->values()->all(),
            'next' => $found->count() > self::PER_PAGE && $last !== null ? $last['at'].'-'.$last['kind'].'-'.$last['id'] : null,
        ];
    }

    /**
     * One page and one more of a kind, from where the last page stopped.
     *
     * @param  Builder<Post>|Builder<Reply>|Builder<GroupMember>  $q
     * @param  array{0: Carbon, 1: string, 2: int}|null  $from
     * @return list<array{at: int, kind: string, id: int, row: Post|Reply|GroupMember}>
     */
    private function page(Builder $q, string $kind, ?array $from): array
    {
        if ($from !== null) {
            [$at, $lastKind, $lastId] = $from;
            $q->where(function ($q) use ($at, $lastKind, $lastId, $kind) {
                $q->where('created_at', '<', $at);
                if (self::RANK[$kind] < self::RANK[$lastKind]) {
                    $q->orWhere('created_at', $at);
                } elseif ($kind === $lastKind) {
                    $q->orWhere(fn ($q) => $q->where('created_at', $at)->where('id', '<', $lastId));
                }
            });
        }

        $out = [];
        foreach ($q->orderByDesc('created_at')->orderByDesc('id')->limit(self::PER_PAGE + 1)->get() as $row) {
            $out[] = ['at' => (int) $row->created_at?->getTimestamp(), 'kind' => $kind, 'id' => (int) $row->id, 'row' => $row];
        }

        return $out;
    }

    /**
     * @param  array{at: int, kind: string, id: int, row: Post|Reply|GroupMember}  $r
     * @param  Collection<int, Group>  $groups
     * @param  list<int>  $tags
     * @return array<string, mixed>
     */
    private function item(array $r, User $user, ?User $viewer, Collection $groups, array $tags): array
    {
        $row = $r['row'];
        $out = ['at' => Carbon::createFromTimestamp($r['at']), 'title' => null, 'url' => null, 'excerpt' => '', 'image' => null, 'fold' => null, 'score' => 0, 'replies' => null, 'best' => false];
        if ($row instanceof GroupMember) {
            /** @var Group $group */
            $group = $groups[$row->group_id];

            return ['kind' => 'joined', 'line' => $group->created_by === $user->id ? 'activity_started_group' : 'activity_joined',
                'place' => [$group->name, $group->url()], 'open' => $this->groups->canView(null, $group)] + $out;
        }
        $post = $row instanceof Post ? $row : $row->post;
        $group = $post->group_id === null ? null : $groups[$post->group_id];
        $post->setRelation('group', $group);
        $tag = $group === null ? $post->primaryTag() : null;
        $tag = $tag instanceof Tag && in_array($tag->id, $tags, true) ? $tag : null;
        $text = RichText::plain($row->body);
        $title = $post->isThread() ? (string) $post->title : '';

        return [
            'kind' => $row instanceof Reply ? 'reply' : ($group === null ? 'discussion' : 'group'),
            'line' => match (true) {
                $row instanceof Reply => 'activity_replied',
                $group === null => 'activity_discussion',
                $post->isThread() => 'activity_thread',
                default => 'activity_posted',
            },
            'place' => $group !== null ? [$group->name, $group->url()] : [(string) $tag?->name, (string) $tag?->url()],
            'open' => $group !== null ? $this->groups->canView(null, $group) : ($tag !== null && $this->tags->canView(null, $tag)),
            'title' => $title !== '' ? $title : Str::limit(RichText::plain($post->body), 90),
            'url' => $post->url().($row instanceof Reply ? '?reply='.$row->id.'#r'.$row->id : ''),
            // An untitled post's words are its title already.
            'excerpt' => $title !== '' || $row instanceof Reply ? Str::limit($text, 220) : '',
            'image' => $row instanceof Post && $row->images->isNotEmpty() ? $row->imageUrl($row->images->first()->id) : null,
            'fold' => $this->mutes->wordIn($viewer, $title, $row->body),
            'score' => (int) $row->score,
            'replies' => $row instanceof Post ? (int) $row->replies_count : null,
            'best' => $row instanceof Reply && $post->solved_reply_id === $row->id,
        ] + $out;
    }
}
