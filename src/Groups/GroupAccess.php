<?php

namespace Forumwright\Groups;

use Forumwright\Access\AccessResolver;
use Forumwright\Models\Group;
use Forumwright\Models\GroupMember;
use Forumwright\Models\User;
use Illuminate\Support\Collection;

/**
 * Who can do what in a group. Two sources, combined:
 *   - the site's roles and permissions, scoped to the group (so Allow here / Block here apply);
 *   - the group's own membership: owners and moderators look after their group, members post in it.
 * Private groups: only active members (and site moderators) see inside.
 */
final class GroupAccess
{
    /** @var array<string, GroupMember|false> "groupId:userId" => membership (false = none) */
    private array $memberships = [];

    public function __construct(private readonly AccessResolver $access) {}

    public function membership(?User $user, Group $group): ?GroupMember
    {
        if ($user === null) {
            return null;
        }
        $key = $group->id.':'.$user->id;
        if (! array_key_exists($key, $this->memberships)) {
            $this->memberships[$key] = GroupMember::query()->where('group_id', $group->id)->where('user_id', $user->id)->first() ?? false;
        }

        return $this->memberships[$key] ?: null;
    }

    /**
     * Load the viewer's memberships for many groups in one query (lists, the directory).
     *
     * @param  Collection<int, Group>  $groups
     */
    public function preload(?User $user, Collection $groups): void
    {
        if ($user === null || $groups->isEmpty()) {
            return;
        }
        $found = GroupMember::query()->where('user_id', $user->id)->whereIn('group_id', $groups->pluck('id')->all())->get()->keyBy('group_id');
        foreach ($groups as $g) {
            $this->memberships[$g->id.':'.$user->id] = $found[$g->id] ?? false;
        }
    }

    /** May they see that there is such a group at all? */
    public function mayRead(?User $user, Group $group): bool
    {
        return ! $group->isGoing() && $this->access->can($user, 'forum.view', $group);
    }

    public function isMember(?User $user, Group $group): bool
    {
        return ! $group->isGoing() && $this->membership($user, $group)?->state === 'active';
    }

    public function canView(?User $user, Group $group): bool
    {
        if ($group->isGoing() || ! $this->access->can($user, 'forum.view', $group)) { // one being deleted: nobody, the site's moderators neither
            return false;
        }

        return ! $group->isPrivate() || $this->isMember($user, $group) || ($user && $this->access->can($user, 'moderate.posts'));
    }

    /** Post and reply: members only, and the site's "Start threads and reply" here. */
    public function canPost(?User $user, Group $group): bool
    {
        return $user !== null && $user->hasVerifiedEmail() && $this->isMember($user, $group) && $this->access->can($user, 'post.create', $group);
    }

    /** Hide, pin, lock, approve: the group's owner and moderators, or the site's moderators. */
    public function canModerate(?User $user, Group $group): bool
    {
        if ($user === null || $group->isGoing()) {
            return false;
        }

        return $this->membership($user, $group)?->isStaff() === true || $this->access->can($user, 'moderate.posts', $group);
    }

    /** Change the group itself (look, privacy, rules, moderators): its owner, or a site admin. */
    public function canManage(?User $user, Group $group): bool
    {
        if ($user === null || $group->isGoing()) {
            return false;
        }
        $m = $this->membership($user, $group);

        return ($m?->state === 'active' && $m->role === GroupMember::OWNER) || $this->access->can($user, 'settings.manage');
    }

    public function flush(): void
    {
        $this->memberships = [];
    }
}
