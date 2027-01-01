<?php

namespace Forumwright\Forum;

use Forumwright\Access\AccessResolver;
use Forumwright\Access\HasPermissionScope;
use Forumwright\Models\Tag;
use Forumwright\Models\User;
use Illuminate\Support\Collection;

/**
 * Who may see a tag, start discussions in it and reply there. A tag is a permission place like a group
 * (Allow here / Block here per role); a tag inside another uses its parent's permissions unless it has its own, however deep.
 * All tags load once per request, so checking every tag on a page costs no extra queries.
 */
final class TagAccess
{
    /** @var Collection<int, Tag>|null */
    private ?Collection $tags = null;

    public function __construct(private readonly AccessResolver $access) {}

    public function canView(?User $user, Tag $tag): bool
    {
        return $this->access->can($user, 'forum.view', $this->placeFor('forum.view', $tag));
    }

    public function canStart(?User $user, Tag $tag): bool
    {
        return $user !== null && $user->hasVerifiedEmail()
            && $tag->moving_to === null // on its way out: nothing new goes in
            && $this->canView($user, $tag)
            && $this->access->can($user, 'discussion.start', $this->placeFor('discussion.start', $tag));
    }

    public function canReply(?User $user, Tag $tag): bool
    {
        return $user !== null && $user->hasVerifiedEmail()
            && $this->canView($user, $tag)
            && $this->access->can($user, 'post.create', $this->placeFor('post.create', $tag));
    }

    /** Only what they can see: a moderator isn't let into a tag for admins only by a report about it. */
    public function canModerate(?User $user, Tag $tag): bool
    {
        return $user !== null && $this->canView($user, $tag) && $this->access->can($user, 'moderate.posts', $this->placeFor('moderate.posts', $tag));
    }

    /** Whether someone who joined a moment ago could start a discussion here. People from other networks get no more than that. */
    public function openToStart(Tag $tag): bool
    {
        return $this->canStart(self::newcomer(), $tag);
    }

    public function openToRead(Tag $tag): bool
    {
        return $this->canView(self::newcomer(), $tag);
    }

    public function openToReply(Tag $tag): bool
    {
        return $this->canReply(self::newcomer(), $tag);
    }

    /** Nobody in particular: a confirmed address, the lowest trust level and no roles of their own. */
    public static function newcomer(): User
    {
        return (new User)->forceFill(['id' => 0, 'trust_level' => 0, 'email_verified_at' => now()])->setRelation('assignedRoles', collect());
    }

    /** The place whose rules apply: the tag itself, or the one it goes by when it has no permissions of its own. */
    public function placeFor(string $permission, Tag $tag): HasPermissionScope
    {
        return $tag->parent_id === null || $tag->own_permissions ? $tag : $tag->ruledBy($this->all());
    }

    /** @return list<int> this tag and every one below it that goes by its permissions */
    public function withFollowers(Tag $tag): array
    {
        $ids = [$tag->id];
        $inside = $this->all()->where('own_permissions', false)->whereNotNull('parent_id')->groupBy('parent_id');
        for ($i = 0; $i < count($ids); $i++) {
            $ids = [...$ids, ...array_values(array_diff($inside->get($ids[$i], collect())->pluck('id')->all(), $ids))];
        }

        return $ids;
    }

    /** @return Collection<int, Tag> every tag, keyed by id, in display order: each one, then those inside it */
    public function all(): Collection
    {
        if ($this->tags !== null) {
            return $this->tags;
        }
        $all = Tag::query()->orderBy('position')->orderBy('name')->get()->keyBy('id');
        $inside = $all->groupBy(fn (Tag $t) => $t->parent_id ?? 0);
        $out = [];
        $next = $inside->get(0, collect())->all();
        while (($tag = array_shift($next)) !== null) {
            if (! isset($out[$tag->id])) {
                $out[$tag->id] = $tag;
                array_unshift($next, ...$inside->get($tag->id, collect())->all());
            }
        }

        return $this->tags = (new Collection($out))->union($all); // two inside each other have no top: they come last
    }

    /** @return Collection<int, Tag> the tags this viewer may see */
    public function visible(?User $user): Collection
    {
        return $this->all()->filter(fn (Tag $t) => $this->canView($user, $t));
    }

    /** @return list<Tag> the tags this one is inside, the top one first; without those this viewer may not see */
    public function above(?User $user, Tag $tag): array
    {
        return array_values(array_filter(array_reverse($this->up($tag)), fn (Tag $t) => $this->canView($user, $t)));
    }

    /** @return list<Tag> every tag this one is inside, the closest first */
    public function up(Tag $tag): array
    {
        $out = [];
        while ($tag->parent_id !== null && ! isset($out[$tag->parent_id]) && ($tag = $this->all()->get($tag->parent_id)) !== null) {
            $out[$tag->id] = $tag;
        }

        return array_values($out);
    }

    /** @return list<int>|null the tags whose discussions wait for an answer: those with the switch on, and every one inside them. Null while none has it. */
    public function waiting(): ?array
    {
        $on = $this->all()->where('waits_for_answer', true);

        return $on->isEmpty() ? null : array_values($this->all()->filter(fn (Tag $t): bool => $on->has($t->id) || $on->hasAny(array_column($this->up($t), 'id')))->pluck('id')->all());
    }

    public function flush(): void
    {
        $this->tags = null;
    }
}
