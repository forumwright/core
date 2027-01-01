<?php

namespace Forumwright\Access;

use Forumwright\Models\Role;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;

/**
 * "Staff only" and "Admins only" for something in one place (who can see, start or reply in a tag) are written as that
 * place's own rules: Block for the roles that aren't staff (or admins), Allow for the ones that are. This says which places
 * are which, and keeps their rules right when who is staff or admin changes. A place for admins only also allows the
 * owner's role by name, which changes nothing for the owner: that's how the two are told apart. Every kind of place that
 * offers them is added here once.
 */
final class StaffOnly
{
    /** Staff are the roles that are allowed this everywhere. */
    public const STAFF = 'moderate.posts';

    /** What a role is allowed everywhere to count as staff, or as admin: one that manages roles could let itself in anyway. */
    public const LEVELS = ['staff' => self::STAFF, 'admins' => 'roles.manage'];

    /** @var array<string, list<string>> kind of place => what can be staff-only there */
    private array $kinds = [];

    public function __construct(private readonly ConnectionInterface $db) {}

    /** @param list<string> $permissions */
    public function add(string $kind, array $permissions): self
    {
        $this->kinds[$kind] = $permissions;

        return $this;
    }

    /**
     * What is staff-only (or for admins only), place by place: the ordinary Member role is left out there, or every role
     * that isn't staff is. The first is enough, because a role made later has no rule there yet.
     *
     * @return array<string, array<int, list<string>>> kind => place id => permissions
     */
    public function places(?string $kind = null, string $level = 'staff'): array
    {
        return $this->byLevel($kind, [$level])[$level];
    }

    /**
     * The same for several levels at once, in as many queries as for one: two, and one for each kind of place.
     *
     * @param  list<string>  $levels
     * @return array<string, array<string, array<int, list<string>>>> level => kind => place id => permissions
     */
    public function byLevel(?string $kind = null, array $levels = ['staff', 'admins']): array
    {
        $out = array_fill_keys($levels, []);
        $kinds = $kind === null ? $this->kinds : array_intersect_key($this->kinds, [$kind => true]);
        if ($kinds === []) {
            return $out;
        }
        $roles = Role::query()->orderBy('id')->get(['id', 'key', 'grants_all']);
        $owner = (int) $roles->first(fn (Role $r) => $r->grants_all)?->id;
        $member = (int) $roles->firstWhere('key', 'member')?->id;
        $holders = $this->db->table('role_permissions')->where(['scope' => '', 'effect' => 'allow'])
            ->whereIn('permission', array_values(array_intersect_key(self::LEVELS, $out)))->get(['role_id', 'permission']);
        $others = [];
        foreach ($levels as $level) {
            $in = $holders->where('permission', self::LEVELS[$level])->map(fn ($r) => (int) $r->role_id)->all();
            $others[$level] = $roles->reject(fn (Role $r) => $r->grants_all || in_array($r->id, $in, true))->pluck('id')->all();
        }
        foreach ($kinds as $name => $permissions) {
            $rules = $this->db->table('role_permissions')->where('scope', $name)->whereIn('permission', $permissions)
                ->where(fn ($q) => $q->where('effect', 'block')->orWhere('role_id', $owner))->get(['scope_id', 'permission', 'role_id']);
            foreach ($rules->groupBy(fn ($r) => $r->scope_id.'|'.$r->permission) as $key => $rows) {
                $blocked = $rows->map(fn ($r) => (int) $r->role_id)->all();
                $level = in_array($owner, $blocked, true) ? 'admins' : 'staff'; // the owner's rule is an Allow, never a Block
                if (isset($others[$level]) && (in_array($member, $blocked, true) || array_diff($others[$level], $blocked) === [])) {
                    [$id, $permission] = explode('|', (string) $key);
                    $out[$level][$name][(int) $id][] = $permission;
                }
            }
        }

        return $out;
    }

    /**
     * A role became staff (or admin), or stopped being it: its rule in the places that were for them only follows. No other
     * role's rule and no other place is touched. True when who can see something changed.
     *
     * @param  array<string, array<int, list<string>>>  $places
     */
    public function follow(Role $role, bool $isStaff, array $places): bool
    {
        if ($role->grants_all || $role->key === 'guest') { // the owner has everything anyway; someone signed out is never staff
            return false;
        }
        $rows = [];
        $sees = false;
        foreach ($places as $kind => $ids) {
            foreach ($ids as $id => $permissions) {
                foreach ($permissions as $permission) {
                    $rows[] = ['role_id' => $role->id, 'permission' => $permission, 'scope' => $kind, 'scope_id' => $id, 'effect' => $isStaff ? 'allow' : 'block'];
                    $sees = $sees || str_ends_with($permission, '.view');
                }
            }
        }
        foreach (array_chunk($rows, 500) as $some) {
            // @phpstan-ignore doors.quietRights (RoleEditor calls this inside its own change and tells everybody afterward)
            $this->db->table('role_permissions')->upsert($some, ['role_id', 'permission', 'scope', 'scope_id'], ['effect']);
        }

        return $sees;
    }

    /** @return list<int> roles that can't moderate posts everywhere (guests included) */
    public function notStaff(): array
    {
        return $this->without('staff');
    }

    /** The ids of everybody who is staff today, the owner too: for a whereIn or whereNotIn, so it's no query of its own. */
    public function people(): Builder
    {
        return $this->db->table('role_user')->join('roles', 'roles.id', '=', 'role_user.role_id')->select('role_user.user_id')
            ->where(fn (Builder $q) => $q->whereNull('role_user.expires_at')->orWhere('role_user.expires_at', '>', now()))
            ->where(fn (Builder $q) => $q->where('roles.grants_all', true)->orWhereIn('roles.id', $this->db->table('role_permissions')
                ->where(['permission' => self::STAFF, 'scope' => '', 'effect' => 'allow'])->select('role_id')));
    }

    /** The role of the site's owner, who may do everything. */
    public function owner(): int
    {
        return (int) Role::query()->where('grants_all', true)->orderBy('id')->value('id');
    }

    /** @return list<int> roles that aren't staff, or aren't admins (guests included, the owner's not) */
    public function without(string $level): array
    {
        $staff = $this->db->table('role_permissions')->where(['permission' => self::LEVELS[$level], 'scope' => '', 'effect' => 'allow'])->pluck('role_id')->all();

        return array_values(Role::query()->where('grants_all', false)->whereNotIn('id', $staff)->pluck('id')->map(fn ($id) => (int) $id)->all());
    }
}
