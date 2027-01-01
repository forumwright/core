<?php

namespace Forumwright\Access;

use Forumwright\Federation\RecallPosts;
use Forumwright\Models\Role;
use Forumwright\Models\User;
use Forumwright\Pages\Renderer;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Every change to roles goes through here, so the rules hold whichever screen (or extension) asks:
 * nobody edits a role at or above their own, the Owner role can't be edited or given away by
 * non-owners, Never is site-wide only, Block is per-place only, and every change is logged. Nobody gives anybody what they
 * can't do themselves, in any way: allowing it, taking away a Never or a Block, or handing out or taking a role that does.
 */
final class RoleEditor
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly AccessResolver $access,
        private readonly PermissionRegistry $registry,
        private readonly AuditLog $log,
        private readonly StaffOnly $staff,
    ) {}

    public function setEffect(User $actor, Role $role, string $permission, ?Effect $effect, ?HasPermissionScope $scope = null): void
    {
        $this->mayEdit($actor, $role);
        if ($role->grants_all) {
            throw ValidationException::withMessages(['permission' => __('forumwright::access.owner_fixed')]);
        }
        $meta = $this->registry->get($permission);
        if ($scope === null && $effect === Effect::Block) {
            throw ValidationException::withMessages(['permission' => __('forumwright::access.block_needs_place')]);
        }
        if ($scope !== null && $effect === Effect::Never) {
            throw ValidationException::withMessages(['permission' => __('forumwright::access.never_site_wide')]);
        }
        if ($scope !== null && ! $meta['scoped']) {
            throw ValidationException::withMessages(['permission' => __('forumwright::access.not_per_place')]);
        }
        $where = ['role_id' => $role->id, 'permission' => $permission, 'scope' => $scope?->permissionScopeType() ?? '', 'scope_id' => $scope?->permissionScopeId() ?? 0];
        $now = $this->db->table('role_permissions')->where($where)->value('effect');
        $frees = in_array($now, [Effect::Never->value, Effect::Block->value], true) && $now !== $effect?->value;
        if (($effect === Effect::Allow || $frees) && ! $this->access->mayGive($actor, $permission, $scope)) {
            throw ValidationException::withMessages(['permission' => __($effect === Effect::Allow ? 'forumwright::access.not_yours_to_give' : 'forumwright::access.not_yours_to_free')]);
        }
        if ($effect === Effect::Never && $now !== Effect::Never->value) {
            $this->notFromEquals($actor, $role);
        }
        $sees = $this->db->transaction(function () use ($where, $effect, $role, $permission, $scope): bool {
            $rule = $this->db->table('role_permissions')->where($where);
            // Who is staff, or admin, decides who gets into the places that are only for them: those follow in the same step.
            $level = $scope === null ? (string) array_search($permission, StaffOnly::LEVELS, true) : '';
            $changes = $level !== '' && ((clone $rule)->value('effect') === Effect::Allow->value) !== ($effect === Effect::Allow);
            $places = $changes ? $this->staff->places(level: $level) : [];
            if ($effect === null) {
                $rule->delete();
            } else {
                $this->db->table('role_permissions')->upsert([$where + ['effect' => $effect->value]], ['role_id', 'permission', 'scope', 'scope_id'], ['effect']);
            }

            return $changes && $this->staff->follow($role, $effect === Effect::Allow, $places);
        });
        $this->log->record($actor, 'role.permission', 'role', $role->id, ['permission' => $permission, 'effect' => $effect->value ?? 'unset', 'scope' => $where['scope'], 'scope_id' => $where['scope_id']]);
        $this->access->changed();
        if ($sees || $permission === 'forum.view') {
            RecallPosts::soon();
            app(Renderer::class)->forget();
        }
    }

    /** @param array{name: string, color: string, description?: string|null} $data */
    public function create(User $actor, array $data): Role
    {
        if (! $this->access->can($actor, 'roles.manage')) {
            throw new AuthorizationException;
        }
        // New roles start just above the automatic ones (trust levels, guests), and always below the
        // actor's own rank, so they can manage what they made.
        $firstAuto = $this->access->roles()->first(fn (Role $r) => $r->isAutomatic());
        $position = max($this->access->rank($actor) + 1, ($firstAuto->position ?? 1000) - 1);
        $role = new Role(['name' => $data['name'], 'color' => $data['color'], 'description' => $data['description'] ?? null, 'position' => $position]);
        $role->save();
        $this->renumber();
        $this->log->record($actor, 'role.create', 'role', $role->id, ['name' => $role->name]);
        $this->access->changed();

        return $role->refresh();
    }

    /** @param array{name: string, color: string, description?: string|null, show_on_profile?: bool, trust_min?: int|null, trust_max?: int|null} $data */
    public function update(User $actor, Role $role, array $data): void
    {
        $this->mayEdit($actor, $role);
        $role->fill(array_intersect_key($data, array_flip(['name', 'color', 'description', 'show_on_profile'])));
        if ($role->auto === Role::AUTO_TRUST && array_key_exists('trust_min', $data)) {
            $role->trust_min = max(0, min(4, (int) $data['trust_min']));
            $role->trust_max = isset($data['trust_max']) ? max($role->trust_min, min(4, (int) $data['trust_max'])) : null;
            if ($role->isDirty(['trust_min', 'trust_max'])) { // some get it, others lose it
                $this->notBeyond('role_beyond_range', $role, [...$this->access->beyond($actor, $role), ...$this->access->beyond($actor, $role, taking: true)]);
                if ($this->db->table('role_permissions')->where('role_id', $role->id)->where('effect', Effect::Never->value)->exists()) {
                    $this->notFromEquals($actor, $role);
                }
            }
        }
        $role->save();
        $this->log->record($actor, 'role.update', 'role', $role->id, ['name' => $role->name]);
        $this->access->changed();
    }

    public function delete(User $actor, Role $role): void
    {
        $this->mayEdit($actor, $role);
        if ($role->isCore()) {
            throw ValidationException::withMessages(['role' => __('forumwright::access.core_role')]);
        }
        $this->notBeyond('role_beyond_taking', $role, $this->access->beyond($actor, $role, taking: true));
        $this->log->record($actor, 'role.delete', 'role', $role->id, ['name' => $role->name]);
        $role->delete();
        $this->renumber();
        $this->access->changed();
    }

    /** Move one place up (-1) or down (+1); never above the actor's own rank, and Owner stays on top. */
    public function move(User $actor, Role $role, int $direction): void
    {
        $this->mayEdit($actor, $role);
        $ordered = $this->access->roles()->values();
        $index = $ordered->search(fn (Role $r) => $r->id === $role->id);
        $swap = $ordered->get($index + ($direction < 0 ? -1 : 1));
        if ($swap === null || $swap->grants_all || $swap->position <= $this->access->rank($actor) && ! $this->isOwner($actor)) {
            return;
        }
        [$a, $b] = [$role->position, $swap->position];
        $this->db->transaction(function () use ($role, $swap, $a, $b) {
            $this->db->table('roles')->where('id', $role->id)->update(['position' => $b]);
            $this->db->table('roles')->where('id', $swap->id)->update(['position' => $a]);
        });
        $this->log->record($actor, 'role.move', 'role', $role->id, ['direction' => $direction < 0 ? 'up' : 'down']);
        $this->access->changed();
    }

    public function give(User $actor, User $member, Role $role, ?Carbon $expiresAt = null): void
    {
        if (! $this->access->canManageRole($actor, $role) || (! $actor->is($member) && ! $this->access->outranks($actor, $member) && ! $this->isOwner($actor))) {
            throw new AuthorizationException(__('forumwright::access.cannot_give'));
        }
        $this->notBeyond('role_beyond', $role, $this->access->beyond($actor, $role));
        $has = $this->db->table('role_user')->where(['role_id' => $role->id, 'user_id' => $member->id])->first(['expires_at']);
        $ends = $has?->expires_at === null ? null : Carbon::parse($has->expires_at);
        $this->db->transaction(function () use ($actor, $member, $role, $expiresAt, $has, $ends): void { // asked and done as one step: see LastOwner
            if ($has !== null && ! $ends?->isPast() && $expiresAt !== null && ($ends === null || $expiresAt->lt($ends))) {
                $this->mayTake($actor, $member, $role); // ending it sooner is taking it, only later
            }
            $this->db->table('role_user')->upsert(
                [['role_id' => $role->id, 'user_id' => $member->id, 'expires_at' => $expiresAt, 'granted_by' => $actor->id, 'created_at' => now()]],
                ['user_id', 'role_id'],
                ['expires_at', 'granted_by'],
            );
        });
        $this->log->record($actor, 'member.role_give', 'user', $member->id, ['role' => $role->name, 'expires_at' => $expiresAt?->toIso8601String()]);
        $this->access->flush();
    }

    public function take(User $actor, User $member, Role $role): void
    {
        if (! $this->access->canManageRole($actor, $role) || (! $this->access->outranks($actor, $member) && ! $this->isOwner($actor))) {
            throw new AuthorizationException(__('forumwright::access.cannot_give'));
        }
        $this->db->transaction(function () use ($actor, $member, $role): void { // asked and done as one step: see LastOwner
            $this->mayTake($actor, $member, $role);
            $this->db->table('role_user')->where('role_id', $role->id)->where('user_id', $member->id)->delete();
        });
        $this->log->record($actor, 'member.role_take', 'user', $member->id, ['role' => $role->name]);
        $this->access->flush();
    }

    private function mayTake(User $actor, User $member, Role $role): void
    {
        // Somebody else has to stay an owner: one whose time runs out doesn't count.
        if ($role->grants_all && $this->db->table('role_user')->where('role_id', $role->id)->where('user_id', '!=', $member->id)->whereNull('expires_at')->doesntExist()) {
            throw ValidationException::withMessages(['role' => __('forumwright::access.last_owner')]);
        }
        if ($role->grants_all) {
            app(LastOwner::class)->stays($member, 'role'); // another owner who can't sign in isn't enough
        }
        $this->notBeyond('role_beyond_taking', $role, $this->access->beyond($actor, $role, taking: true));
    }

    /**
     * A Never takes something from everybody who has the role, whatever else they have. Like taking a role away (take()), that's
     * only for an actor to do to people below them: not to somebody at their own rank or above who has this role too. Owners are never hit.
     */
    private function notFromEquals(User $actor, Role $role): void
    {
        if ($this->isOwner($actor) || ! in_array($role->auto, [null, Role::AUTO_TRUST], true)) {
            return;
        }
        $lasts = fn (Builder $q) => $q->whereNull('role_user.expires_at')->orWhere('role_user.expires_at', '>', now());
        $has = $role->auto === null
            ? $this->db->table('role_user')->where('role_id', $role->id)->where($lasts)->select('user_id')
            : $this->db->table('users')->where('trust_level', '>=', (int) $role->trust_min)->when($role->trust_max !== null, fn (Builder $q) => $q->where('trust_level', '<=', $role->trust_max))->select('id');
        $hit = $this->db->table('role_user')->join('roles', 'roles.id', '=', 'role_user.role_id')
            ->where('roles.position', '<=', $this->access->rank($actor))->where('roles.grants_all', false)
            ->where('role_user.user_id', '!=', $actor->id)->where($lasts)->whereIn('role_user.user_id', $has)->exists();
        if ($hit) {
            throw new AuthorizationException(__('forumwright::access.never_from_equals', ['role' => $role->name]));
        }
    }

    /** @param list<string> $beyond */
    private function notBeyond(string $why, Role $role, array $beyond): void
    {
        if ($beyond !== []) {
            $list = implode(', ', array_map(mb_strtolower(...), array_slice(array_unique($beyond), 0, 4))).(count($beyond) > 4 ? '…' : '');
            throw new AuthorizationException(__('forumwright::access.'.$why, ['role' => $role->name, 'list' => $list]));
        }
    }

    private function mayEdit(User $actor, Role $role): void
    {
        if ($this->isOwner($actor)) {
            return; // Owners edit every role (the Owner role's permissions stay fixed: see setEffect)
        }
        if (! $this->access->can($actor, 'roles.manage') || $role->position <= $this->access->rank($actor)) {
            throw new AuthorizationException(__('forumwright::access.cannot_edit_role'));
        }
    }

    private function isOwner(User $user): bool
    {
        return $this->access->rolesFor($user)->contains(fn (Role $r) => $r->grants_all);
    }

    /** Keep positions 0, 10, 20… so a move is always a clean swap. */
    private function renumber(): void
    {
        $this->access->changed();
        foreach ($this->access->roles()->values() as $i => $role) {
            if ($role->position !== $i * 10) {
                $this->db->table('roles')->where('id', $role->id)->update(['position' => $i * 10]);
            }
        }
        $this->access->changed();
    }
}
