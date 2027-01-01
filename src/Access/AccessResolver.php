<?php

namespace Forumwright\Access;

use Forumwright\Door\Door;
use Forumwright\Models\Role;
use Forumwright\Models\User;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Collection;

/**
 * Decides every "can they?". The rules, in order:
 *   1. Suspended or deleted members can do nothing. A role that grants everything (Owner) allows.
 *   2. NEVER from any of the member's roles, site-wide, denies. Nothing overrides it.
 *   3. In a place: if any of their roles has a rule for that place, ALLOW HERE from any role allows,
 *      otherwise BLOCK HERE denies.
 *   4. Site-wide: ALLOW from any role allows. Otherwise it's not allowed (nothing said yes).
 *
 * All roles and all rules load once per request (two queries), so checking 20 permissions on a page
 * costs the same as checking one, plus one query per member for their assigned roles.
 */
final class AccessResolver
{
    /** @var Collection<int, Role>|null */
    private ?Collection $roles = null;

    /** @var array<int, array<string, list<array{scope: string, scope_id: int, effect: Effect}>>>|null role_id => permission => rules */
    private ?array $rules = null;

    /** @var array<int, list<int>> user id => assigned role ids */
    private array $assigned = [];

    public function __construct(private readonly ConnectionInterface $db, private readonly PermissionRegistry $registry) {}

    public function can(?User $user, string $permission, ?HasPermissionScope $scope = null): bool
    {
        return $this->decide($user, $permission, $scope)->allowed;
    }

    public function decide(?User $user, string $permission, ?HasPermissionScope $scope = null): Decision
    {
        if (! $this->registry->has($permission)) {
            throw new \InvalidArgumentException("Unknown permission {$permission}: register it with Extend\\Permission.");
        }
        if ($user !== null && ($user->suspended_at !== null || $user->anonymized_at !== null)) {
            return new Decision(false, __('forumwright::access.reason_suspended'));
        }
        if ($user === null && app(Door::class)->keepsGuestsOut()) { // whatever the role for guests says: it counts again when the community opens
            return new Decision(false, __('forumwright::access.reason_closed'));
        }
        $roles = $this->rolesFor($scope === null ? $user : $this->inPlaces($user));
        $label = $this->registry->get($permission)['label'];
        $where = $scope?->permissionScopeLabel();

        if (($owner = $roles->first(fn (Role $r) => $r->grants_all)) !== null) {
            return new Decision(true, __('forumwright::access.reason_owner', ['role' => $owner->name]), [
                $this->step($owner, __('forumwright::access.everywhere'), 'all', __('forumwright::access.outcome_all'), true),
            ]);
        }

        $steps = [];
        $never = null;
        $allowHere = null;
        $blockHere = null;
        $allow = null;
        foreach ($roles as $role) {
            $rules = $this->rules()[$role->id][$permission] ?? [];
            $site = null;
            $here = null;
            foreach ($rules as $rule) {
                if ($rule['scope'] === '') {
                    $site = $rule['effect'];
                } elseif ($scope !== null && $rule['scope'] === $scope->permissionScopeType() && $rule['scope_id'] === $scope->permissionScopeId()) {
                    $here = $rule['effect'];
                }
            }
            if ($site === Effect::Never) {
                $never ??= $role;
            } elseif ($site === Effect::Allow) {
                $allow ??= $role;
            }
            if ($here === Effect::Allow) {
                $allowHere ??= $role;
            } elseif ($here === Effect::Block) {
                $blockHere ??= $role;
            }
            $steps[] = ['role' => $role, 'site' => $site, 'here' => $here];
        }

        if ($never !== null) {
            $decider = [$never->id, 'site'];
            $result = new Decision(false, __('forumwright::access.reason_never', ['role' => $never->name, 'permission' => mb_strtolower($label)]));
        } elseif ($allowHere !== null) {
            $decider = [$allowHere->id, 'here'];
            $result = new Decision(true, __('forumwright::access.reason_allow_here', ['role' => $allowHere->name, 'where' => (string) $where]));
        } elseif ($blockHere !== null) {
            $decider = [$blockHere->id, 'here'];
            $result = new Decision(false, __('forumwright::access.reason_block_here', ['role' => $blockHere->name, 'where' => (string) $where]));
        } elseif ($allow !== null) {
            $decider = [$allow->id, 'site'];
            $result = new Decision(true, __('forumwright::access.reason_allow', ['role' => $allow->name]));
        } else {
            $decider = null;
            $result = new Decision(false, __('forumwright::access.reason_unset'));
        }

        $explained = [];
        foreach ($steps as ['role' => $role, 'site' => $site, 'here' => $here]) {
            if ($scope !== null && $here !== null) {
                $explained[] = $this->step($role, (string) $where, $here->value, $this->outcome($here), $decider === [$role->id, 'here']);
            }
            $explained[] = $this->step($role, __('forumwright::access.everywhere'), $site->value ?? 'unset', $this->outcome($site), $decider === [$role->id, 'site']);
        }

        return new Decision($result->allowed, $result->reason, $explained);
    }

    /**
     * "Members" means members. In a place (a tag, a group, a section of the knowledge base) somebody whose address isn't
     * confirmed, or who still waits for the team's yes, is asked as a visitor: they read there what a visitor reads, as at
     * the door of a closed community (Door::lets). The owner is never outside. Lists, counts, search, feeds and notices ask here.
     */
    private function inPlaces(?User $user): ?User
    {
        return $user === null || $user->hasArrived() || $this->rolesFor($user)->contains(fn (Role $r) => $r->grants_all) ? $user : null;
    }

    /**
     * The member's roles right now, highest first: assigned (not expired) plus automatic ones.
     *
     * @return Collection<int, Role>
     */
    public function rolesFor(?User $user): Collection
    {
        $all = $this->roles();
        if ($user === null) {
            return $all->filter(fn (Role $r) => $r->auto === Role::AUTO_GUEST)->values();
        }
        if (! isset($this->assigned[$user->id]) && $user->relationLoaded('assignedRoles')) {
            // A list page eager-loaded them: no query per row.
            $ids = [];
            foreach ($user->assignedRoles as $r) {
                $expires = $r->pivot?->getAttribute('expires_at');
                if ($expires === null || now()->lt($expires)) {
                    $ids[] = (int) $r->getKey();
                }
            }
            $this->assigned[$user->id] = $ids;
        }
        $assigned = $this->assigned[$user->id] ??= $this->db->table('role_user')
            ->where('user_id', $user->id)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->pluck('role_id')->map(fn ($id) => (int) $id)->all();

        return $all->filter(function (Role $r) use ($user, $assigned) {
            return match ($r->auto) {
                null => in_array($r->id, $assigned, true),
                Role::AUTO_TRUST => $user->trust_level >= (int) $r->trust_min && ($r->trust_max === null || $user->trust_level <= $r->trust_max),
                Role::AUTO_PENDING => $user->awaiting_approval_at !== null,
                default => false,
            };
        })->values();
    }

    /** The member's highest place in the role list (0 = top). Members with no ranked role sit at the bottom. */
    public function rank(?User $user): int
    {
        return (int) ($this->rolesFor($user)->min('position') ?? PHP_INT_MAX);
    }

    /** Can $actor act on $target (suspend, change roles, trust)? Only on members strictly below them. */
    public function outranks(User $actor, User $target): bool
    {
        if ($actor->is($target)) {
            return false;
        }
        if ($this->rolesFor($actor)->contains(fn (Role $r) => $r->grants_all)) {
            return ! $this->rolesFor($target)->contains(fn (Role $r) => $r->grants_all);
        }

        return $this->rank($actor) < $this->rank($target);
    }

    /** Can $actor give or take $role? Needs roles.manage and a role strictly above it (Owners: any but Owner). */
    public function canManageRole(User $actor, Role $role): bool
    {
        if ($role->isAutomatic()) {
            return false;
        }
        $isOwner = $this->rolesFor($actor)->contains(fn (Role $r) => $r->grants_all);
        if ($role->grants_all) {
            return $isOwner;
        }

        return $isOwner || ($this->can($actor, 'roles.manage') && $this->rank($actor) < $role->position);
    }

    /**
     * What a role would give that $actor can't do themselves, or with $taking: what losing it would give back (its Nevers and
     * its Blocks). Giving, taking, deleting a role and changing who gets it automatically all ask this first.
     *
     * @return list<string> the permissions' names; none for an owner
     */
    public function beyond(User $actor, Role $role, bool $taking = false): array
    {
        // Every member has one of these: what they all block in a place stays blocked there, whichever other role goes.
        $everybody = $this->roles()->filter(fn (Role $r) => $r->auto === Role::AUTO_TRUST && $r->id !== $role->id);
        $out = [];
        foreach ($this->rules()[$role->id] ?? [] as $permission => $rules) {
            foreach ($rules as $rule) {
                if (($rule['effect'] === Effect::Allow) === $taking || ! $this->registry->has($permission)
                    || ($rule['effect'] === Effect::Block && $everybody->isNotEmpty() && $everybody->every(fn (Role $r) => in_array($rule, $this->rules()[$r->id][$permission] ?? [], false)))) {
                    continue;
                }
                if (! $this->mayGive($actor, $permission, $rule['scope'] === '' ? null : self::place($rule['scope'], $rule['scope_id']))) {
                    $out[] = $this->registry->get($permission)['label'];
                }
            }
        }

        return array_values(array_unique($out));
    }

    /** Whether $actor may let somebody do this: only what they can do themselves. */
    public function mayGive(User $actor, string $permission, ?HasPermissionScope $place = null): bool
    {
        return $this->can($actor, $permission, $place) || $this->byOwnRole($actor, $permission, $place);
    }

    /**
     * Whether a role they were given allows it, apart from the Nevers that come with their trust level: an admin on their first
     * day can't post links yet, and still makes somebody a moderator who can.
     */
    public function byOwnRole(User $actor, string $permission, ?HasPermissionScope $place = null): bool
    {
        if ($actor->suspended_at !== null) {
            return false;
        }
        $allow = $allowHere = $blockHere = false;
        foreach ($this->rolesFor($actor) as $role) {
            foreach ($this->rules()[$role->id][$permission] ?? [] as $rule) {
                $here = $place !== null && $rule['scope'] === $place->permissionScopeType() && $rule['scope_id'] === $place->permissionScopeId();
                $given = ! $role->isAutomatic();
                if ($given && $rule['effect'] === Effect::Never) {
                    return false;
                }
                $allow = $allow || ($given && $rule['scope'] === '' && $rule['effect'] === Effect::Allow);
                $allowHere = $allowHere || ($given && $here && $rule['effect'] === Effect::Allow);
                $blockHere = $blockHere || ($here && $rule['effect'] === Effect::Block);
            }
        }

        return $allowHere || ($allow && ! $blockHere);
    }

    private static function place(string $type, int $id): HasPermissionScope
    {
        return new class($type, $id) implements HasPermissionScope
        {
            public function __construct(private readonly string $type, private readonly int $id) {}

            public function permissionScopeType(): string
            {
                return $this->type;
            }

            public function permissionScopeId(): int
            {
                return $this->id;
            }

            public function permissionScopeLabel(): string
            {
                return '';
            }
        };
    }

    /**
     * For somebody who has this right on the whole site: the only places of one kind (groups, say) they can be kept out
     * of. Whether they are is for can() to say, place by place. Not a full list of exceptions: a rule that allows it in
     * one place isn't here. Empty for somebody who may do everything. From the rules this request has read anyway.
     *
     * @return list<int>
     */
    public function blockedIn(User $user, string $permission, string $type): array
    {
        if ($this->rolesFor($user)->contains(fn (Role $r) => $r->grants_all)) {
            return [];
        }
        $ids = [];
        foreach ($this->rules() as $permissions) {
            foreach ($permissions[$permission] ?? [] as $rule) {
                if ($rule['scope'] === $type && $rule['effect'] === Effect::Block) {
                    $ids[$rule['scope_id']] = $rule['scope_id'];
                }
            }
        }

        return array_values($ids);
    }

    /**
     * The answer for a kind of place, for all of them at once: what holds where no rule names the place, and the places
     * where it's the other way round. For lists, which can't ask can() row by row before they count and cut.
     *
     * @return array{0: bool, 1: list<int>} the answer without a place, and the places with the other answer
     */
    public function exceptions(?User $user, string $permission, string $type): array
    {
        $everywhere = $this->can($this->inPlaces($user), $permission); // as in each place: see inPlaces()
        $ids = [];
        foreach ($this->rules() as $permissions) {
            foreach ($permissions[$permission] ?? [] as $rule) {
                if ($rule['scope'] === $type) {
                    $ids[$rule['scope_id']] = $rule['scope_id'];
                }
            }
        }

        return [$everywhere, array_values(array_filter($ids, fn (int $id): bool => $this->can($user, $permission, self::place($type, $id)) !== $everywhere))];
    }

    /** @return Collection<int, Role> */
    public function roles(): Collection
    {
        return $this->roles ??= Role::query()->orderBy('position')->orderBy('id')->get();
    }

    /** After roles or rules were changed: read them again, and tell what keeps an answer of theirs. */
    public function changed(): void
    {
        $this->flush();
        event(new RulesChanged);
    }

    /** Read them again when they're asked for next (a new piece of work in the same process, tests). */
    public function flush(): void
    {
        $this->roles = null;
        $this->rules = null;
        $this->assigned = [];
    }

    /** @return array<int, array<string, list<array{scope: string, scope_id: int, effect: Effect}>>> */
    private function rules(): array
    {
        if ($this->rules !== null) {
            return $this->rules;
        }
        $rules = [];
        foreach ($this->db->table('role_permissions')->get(['role_id', 'permission', 'scope', 'scope_id', 'effect']) as $row) {
            $effect = Effect::tryFrom((string) $row->effect);
            if ($effect === null) {
                continue;
            }
            $rules[(int) $row->role_id][(string) $row->permission][] = ['scope' => (string) $row->scope, 'scope_id' => (int) $row->scope_id, 'effect' => $effect];
        }

        return $this->rules = $rules;
    }

    private function outcome(?Effect $effect): string
    {
        return match ($effect) {
            Effect::Allow => __('forumwright::access.outcome_allow'),
            Effect::Never => __('forumwright::access.outcome_never'),
            Effect::Block => __('forumwright::access.outcome_block'),
            null => __('forumwright::access.outcome_unset'),
        };
    }

    /** @return array{role: string, color: string, where: string, effect: string, outcome: string, decides: bool} */
    private function step(Role $role, string $where, string $effect, string $outcome, bool $decides): array
    {
        return ['role' => $role->name, 'color' => $role->color, 'where' => $where, 'effect' => $effect, 'outcome' => $outcome, 'decides' => $decides];
    }
}
