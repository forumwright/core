<?php

namespace Forumwright\Members\Gifts;

use Forumwright\Access\AccessResolver;
use Forumwright\Access\RoleEditor;
use Forumwright\Models\Role;
use Forumwright\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * A role. Only one that whoever chose it may give, asked again each time, and never one that opens the admin: whoever
 * can buy that would be staff.
 */
final class RoleGift extends Gift
{
    public function __construct(private readonly RoleEditor $roles, private readonly AccessResolver $access) {}

    public function key(): string
    {
        return 'role';
    }

    public function name(): string
    {
        return __('forumwright::gifts.role');
    }

    public function help(): string
    {
        return __('forumwright::gifts.role_help');
    }

    public function choices(User $by): array
    {
        return $this->access->roles()->filter(fn (Role $r) => ! $this->opensAdmin($r) && $this->access->canManageRole($by, $r) && $this->access->beyond($by, $r) === [])
            ->mapWithKeys(fn (Role $r) => [(string) $r->id => $r->name])->all();
    }

    public function give(User $to, string $what, User $by): bool
    {
        $role = Role::query()->find((int) $what) ?? throw new RuntimeException(__('forumwright::gifts.role_gone'));
        if ($this->opensAdmin($role)) {
            throw new RuntimeException(__('forumwright::gifts.role_admin', ['role' => $role->name]));
        }
        if (DB::table('role_user')->where('role_id', $role->id)->where('user_id', $to->id)->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->exists()) {
            return false;
        }
        $this->roles->give($by, $to, $role);

        return true;
    }

    public function takeBack(User $from, string $what, ?User $by): void
    {
        $role = Role::query()->find((int) $what);
        if ($role !== null && DB::table('role_user')->where('role_id', $role->id)->where('user_id', $from->id)->exists()) {
            $this->roles->take($by ?? throw new RuntimeException(__('forumwright::gifts.nobody')), $from, $role);
        }
    }

    private function opensAdmin(Role $role): bool
    {
        return $role->grants_all || $role->isAutomatic()
            || DB::table('role_permissions')->where('role_id', $role->id)->where('permission', 'admin.access')->where('effect', 'allow')->exists();
    }
}
