<?php

namespace Forumwright\Members;

use Forumwright\Content\RichText;
use Forumwright\Forum\PostAccess;
use Forumwright\Forum\TagAccess;
use Forumwright\Groups\GroupAccess;
use Forumwright\Models\Group;
use Forumwright\Models\Post;
use Forumwright\Models\Reply;
use Forumwright\Models\Tag;
use Forumwright\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The people, tags, groups and threads behind muted numbers, without those closed to this member now: what they may
 * mute, and what their Muted page and their download may name.
 */
final class MuteTargets
{
    public const KINDS = ['person', 'tag', 'group', 'thread'];

    public function __construct(private readonly PostAccess $posts, private readonly GroupAccess $groups, private readonly TagAccess $tags) {}

    /**
     * @param  list<int>  $ids
     * @return Collection<int, covariant User|Tag|Group|Post> keyed by id
     */
    public function seenBy(User $user, string $kind, array $ids): Collection
    {
        if ($ids === []) {
            return new Collection;
        }
        if ($kind === 'group') {
            $groups = Group::query()->whereIn('id', $ids)->get()->keyBy('id');
            $this->groups->preload($user, $groups);

            return $groups->filter(fn (Group $g) => $this->groups->canView($user, $g));
        }

        return match ($kind) {
            // Someone whose address isn't confirmed (a new one, an import) can be muted once the site shows something of theirs.
            'person' => User::query()->whereIn('id', $ids)->whereNull('anonymized_at')->where(fn (Builder $q) => $q->whereNotNull('email_verified_at')
                ->orWhereExists(Post::query()->whereColumn('posts.user_id', 'users.id')->whereNull('hidden_at')->toBase())
                ->orWhereExists(Reply::query()->whereColumn('replies.user_id', 'users.id')->whereNull('hidden_at')->toBase()))->get(['id', 'handle', 'display_name', 'avatar_path'])->keyBy('id'),
            'tag' => $this->tags->visible($user)->only($ids),
            default => $this->posts->known($user, $ids),
        };
    }

    public static function name(User|Tag|Group|Post $of): string
    {
        return match (true) {
            $of instanceof User => $of->display_name.' @'.$of->handle,
            $of instanceof Post => $of->title ?: Str::limit(RichText::plain($of->body), 60),
            default => $of->name,
        };
    }
}
