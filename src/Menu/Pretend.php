<?php

namespace Forumwright\Menu;

use Forumwright\Door\Door;
use Forumwright\Models\Role;
use Forumwright\Models\User;

/** Whom the menu builder's picture is drawn for. A member here is nobody real, and is never saved. */
final readonly class Pretend
{
    /** @param list<int> $in groups they're in */
    private function __construct(public ?User $as, public array $in = []) {}

    /** guest, member, role:3 or group:7. Anything else is a visitor, who sees the least. */
    public static function from(string $who): self
    {
        [$kind, $id] = explode(':', $who, 2) + [1 => ''];

        return match ($kind) {
            'member' => new self(self::member()),
            'role' => ($role = Role::query()->find((int) $id)) === null ? new self(null) : new self(self::member($role)),
            'group' => new self(self::member(), [(int) $id]),
            default => new self(null),
        };
    }

    /**
     * Who can be picked: a visitor, a member, and whoever sees something else in this menu. A closed community shows visitors no
     * menu, so there it begins with a member.
     *
     * @param  list<array<string, mixed>>  $list
     * @return array<string, string>
     */
    public static function choices(array $list, User $me): array
    {
        $roles = $groups = [];
        foreach ($list as $entry) {
            foreach ([$entry, ...($entry['kids'] ?? [])] as $e) {
                foreach ([$e['who'] ?? '', $e['fact']['for'] ?? '', ($e['fact']['private'] ?? false) ? $e['to'] : ''] as $of) {
                    [$kind, $ids] = explode(':', $of, 2) + [1 => ''];
                    $kind === 'roles' && array_push($roles, ...array_map(intval(...), explode(',', $ids)));
                    $kind === 'group' && $groups[] = (int) $ids;
                }
            }
        }
        $out = (app(Door::class)->closed() ? [] : ['guest' => 'A visitor']) + ['member' => 'A member'];
        foreach (array_slice(app(GroupNames::class)->named($groups, $me), 0, 3, true) as $id => $name) {
            $out['group:'.$id] = 'In '.($name === GroupNames::NONE ? lcfirst($name) : $name);
        }
        // Moderators see more than members in most menus, so one of their roles is always there.
        foreach (Role::query()->whereNull('auto')->where('grants_all', false)->orderBy('position')->get(['id', 'name']) as $n => $role) {
            if (($n < 2 || in_array($role->id, $roles, true)) && count($out) < 7) {
                $out['role:'.$role->id] = $role->name;
            }
        }

        return $out;
    }

    private static function member(?Role $role = null): User
    {
        // A number nobody has, and another for each role: what somebody may do is remembered by it.
        $user = (new User)->forceFill(['id' => $role === null ? 0 : -$role->id, 'handle' => '', 'display_name' => '', 'trust_level' => 1, 'suspended_at' => null, 'anonymized_at' => null, 'awaiting_approval_at' => null]);

        return $user->setRelation('assignedRoles', $user->newCollection($role === null ? [] : [$role]));
    }
}
