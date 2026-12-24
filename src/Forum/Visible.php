<?php

namespace Forumwright\Forum;

use Forumwright\Groups\GroupAccess;
use Forumwright\Members\Mutes;
use Forumwright\Models\Group;
use Forumwright\Models\GroupMember;
use Forumwright\Models\Post;
use Forumwright\Models\Reply;
use Forumwright\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Everything a viewer may see, in one place: the groups they can open (public ones, plus private ones they belong
 * to, each passing forum.view), the tags they can read, and the posts in those. The feed, Live now, Waiting for an
 * answer, the rings and search all start from here, so none of them can ever show more than the group page would.
 *
 * For extensions too: this stays as it is within a major version.
 */
final class Visible
{
    /** Groups looked at: plenty for a community; a bigger one wants a stored per-viewer list. */
    public const GROUP_LIMIT = 500;

    public function __construct(private readonly GroupAccess $access, private readonly TagAccess $tags, private readonly Mutes $mutes) {}

    /**
     * The replies this viewer may see: not hidden, in a discussion or post they may see, and not by someone they muted.
     *
     * @return Builder<Reply>
     */
    public function replies(?User $viewer): Builder
    {
        return Reply::query()->whereNull('hidden_at')->whereIn('post_id', $this->for($viewer)['posts']->select('posts.id'))
            ->where(fn ($q) => $q->whereNull('user_id')->orWhereNotIn('user_id', $this->mutes->of($viewer)['person']));
    }

    /**
     * @param  list<int>|null  $among  only look at these groups (someone's own); null: all
     * @param  bool  $mutes  leave out what the viewer muted
     * @return array{groups: Collection<int, Group>, memberOf: list<int>, tags: list<int>, posts: Builder<Post>}
     */
    public function for(?User $viewer, ?array $among = null, bool $mutes = true): array
    {
        $memberOf = $viewer
            ? GroupMember::query()->where('user_id', $viewer->id)->where('state', 'active')->pluck('group_id')->map(fn ($id) => (int) $id)->all()
            : [];
        // A course's own group is reached through the course only: never in the feed, search or Live now.
        $groups = Group::query()->whereNull('course_id')->when($among !== null, fn ($q) => $q->whereIn('id', $among))
            ->where(fn ($q) => $q->where('visibility', Group::PUBLIC)->when($memberOf !== [], fn ($q) => $q->orWhereIn('id', $memberOf)))
            ->orderByDesc('members_count')->orderBy('id')->limit(self::GROUP_LIMIT)->get();
        $this->access->preload($viewer, $groups);
        $visible = $groups->filter(fn (Group $g) => $this->access->canView($viewer, $g))->keyBy('id');
        $tags = $this->tags->visible($viewer)->keys()->map(fn ($id) => (int) $id)->all();
        $posts = Post::query()->whereNull('hidden_at')
            ->where(fn ($q) => $q->whereIn('group_id', $visible->keys()->all())
                ->orWhere(fn ($q) => $q->whereNull('group_id')->whereIn('main_tag_id', $tags ?: [0])));
        // What they muted (people, threads, tags, groups) leaves the feed, search and the Live box too.
        if ($mutes) {
            $this->mutes->hidePosts($posts, $viewer);
        }

        return ['groups' => $visible, 'memberOf' => $memberOf, 'tags' => $tags, 'posts' => $posts];
    }
}
