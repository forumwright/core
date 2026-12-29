<?php

namespace Forumwright\Forum;

use Forumwright\Access\AccessResolver;
use Forumwright\Access\HasPermissionScope;
use Forumwright\Groups\GroupAccess;
use Forumwright\Models\Group;
use Forumwright\Models\Post;
use Forumwright\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * One answer for any post, in a group or in the open forum: may this person see it, reply, moderate?
 * A group post asks its group; a discussion asks its main tag.
 *
 * For extensions too: this stays as it is within a major version.
 */
final class PostAccess
{
    public function __construct(private readonly GroupAccess $groups, private readonly TagAccess $tags, private readonly AccessResolver $access) {}

    public function canView(?User $user, Post $post): bool
    {
        if (! $post->isDiscussion()) {
            return $this->groups->canView($user, $this->group($post));
        }
        $tag = $post->primaryTag();

        return $tag !== null && $this->tags->canView($user, $tag);
    }

    /**
     * Whether its thread can be read: seen, and not hidden by a moderator (unless they may moderate it). A post its
     * author deleted still reads as a tombstone with its replies, as the thread page shows it.
     */
    public function canRead(?User $user, Post $post): bool
    {
        return $this->canView($user, $post)
            && ($post->hidden_at === null || $post->hidden_reason === 'deleted by author' || $this->canModerate($user, $post));
    }

    /** Whether they may learn anything about it, its title included: they can read it, or they wrote it. */
    public function knows(?User $user, Post $post): bool
    {
        return ($user !== null && $post->user_id === $user->id && ($post->isDiscussion() || ! $this->group($post)->isGoing())) || $this->canRead($user, $post);
    }

    /**
     * The posts behind stored numbers (what someone muted, was told about, answered by email), without those closed
     * to them now. The same few queries however many there are.
     *
     * @param  list<int>  $ids
     * @return Collection<int, Post> keyed by id
     */
    public function known(?User $user, array $ids): Collection
    {
        $posts = $ids === [] ? new Collection : Post::query()->whereIn('id', $ids)->with(['group', 'tags'])->get()->keyBy('id');
        $this->groups->preload($user, $posts->pluck('group')->filter()->unique('id')->values());

        return $posts->filter(fn (Post $p) => $this->knows($user, $p));
    }

    public function canReply(?User $user, Post $post): bool
    {
        if (! $post->isDiscussion()) {
            return $this->groups->canPost($user, $this->group($post));
        }
        $tag = $post->primaryTag();

        return $tag !== null && $this->tags->canReply($user, $tag);
    }

    /** Whether people from other networks may answer: in a discussion, what someone new here may. */
    public function openToReply(Post $post): bool
    {
        return ! $post->isDiscussion() || (($tag = $post->primaryTag()) !== null && $this->tags->openToReply($tag));
    }

    public function canModerate(?User $user, Post $post): bool
    {
        if (! $post->isDiscussion()) {
            return $this->groups->canModerate($user, $this->group($post));
        }
        $tag = $post->primaryTag();

        return $tag !== null && $this->tags->canModerate($user, $tag);
    }

    /** Whether they may change and delete what they wrote here ("Edit and delete their own posts"). */
    public function canEditOwn(?User $user, Post $post): bool
    {
        return $user !== null && $this->access->can($user, 'post.edit_own', $this->place($post, 'post.edit_own'));
    }

    public function canReport(?User $user, Post $post): bool
    {
        return $user !== null && $this->access->can($user, 'post.report', $this->place($post, 'post.report'));
    }

    /** Where per-place permissions (links, pictures) are read for this post. */
    public function place(Post $post, string $permission): ?HasPermissionScope
    {
        if (! $post->isDiscussion()) {
            return $this->group($post);
        }
        $tag = $post->primaryTag();

        return $tag !== null ? $this->tags->placeFor($permission, $tag) : null;
    }

    private function group(Post $post): Group
    {
        return $post->relationLoaded('group') && $post->group !== null ? $post->group : $post->group()->firstOrFail();
    }
}
