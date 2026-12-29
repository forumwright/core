<?php

namespace Forumwright\Access;

use Forumwright\Models\Role;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * "Everyone, members, staff or admins only" for one permission in one place (a tag, a knowledge base section), written as ordinary
 * place rules: Block here for the roles left out, so the access checker explains them like any other. Everyone means the
 * site's own rules (no rules here); who is staff or admin, and keeping these rules right when that changes, is StaffOnly's.
 */
final class PlaceLevels
{
    public const EVERYONE = 'everyone';

    public const MEMBERS = 'members';

    public const STAFF = 'staff';

    public const ADMINS = 'admins';

    /** From the widest to the narrowest. */
    public const LEVELS = [self::EVERYONE, self::MEMBERS, self::STAFF, self::ADMINS];

    public function __construct(private readonly ConnectionInterface $db, private readonly AccessResolver $access, private readonly StaffOnly $staff) {}

    /**
     * Every place of a kind (one added to StaffOnly) that isn't open to everyone, in a fixed number of queries.
     *
     * @param  list<string>  $permissions
     * @return array<string, string> "place id|permission" => members, staff or admins
     */
    public function read(string $scope, array $permissions): array
    {
        $places = $this->staff->byLevel($scope);
        $staff = $places[self::STAFF][$scope] ?? [];
        $admins = $places[self::ADMINS][$scope] ?? [];
        $out = [];
        foreach ($this->db->table('role_permissions')->where(['scope' => $scope, 'effect' => 'block'])->whereIn('permission', $permissions)->distinct()->get(['scope_id', 'permission']) as $r) {
            $out[$r->scope_id.'|'.$r->permission] = match (true) {
                in_array($r->permission, $admins[(int) $r->scope_id] ?? [], true) => self::ADMINS,
                in_array($r->permission, $staff[(int) $r->scope_id] ?? [], true) => self::STAFF,
                default => self::MEMBERS,
            };
        }

        return $out;
    }

    public function write(string $permission, HasPermissionScope $place, string $level): void
    {
        $where = ['permission' => $permission, 'scope' => $place->permissionScopeType(), 'scope_id' => $place->permissionScopeId()];
        $guest = $this->ids(Role::query()->where('key', 'guest'));
        $blocked = match ($level) {
            self::STAFF, self::ADMINS => $this->staff->without($level),
            self::MEMBERS => $guest,
            default => [],
        };
        // A member holds several roles (a moderator is also a Member), and a Block here on any of them wins unless one
        // of their roles is allowed here: so the roles still let in are allowed here too.
        $allowed = $blocked === [] ? [] : array_diff($this->ids(Role::query()->where('grants_all', false)), $blocked, $guest);
        if ($level === self::ADMINS) { // changes nothing for the owner: it's how "Admins only" is told from "Staff"
            $allowed[] = $this->staff->owner();
        }
        $rows = [];
        foreach (['block' => $blocked, 'allow' => $allowed] as $effect => $roles) {
            foreach ($roles as $role) {
                $rows[] = ['role_id' => $role, 'effect' => $effect] + $where;
            }
        }
        $this->db->transaction(function () use ($where, $rows) {
            $this->db->table('role_permissions')->where($where)->delete();
            $this->db->table('role_permissions')->insert($rows);
        });
        $this->access->changed();
    }

    /**
     * @param  Builder<Role>  $roles
     * @return list<int>
     */
    private function ids(Builder $roles): array
    {
        return array_values($roles->pluck('id')->map(fn ($id) => (int) $id)->all());
    }
}
