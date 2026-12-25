<?php

namespace Forumwright\Members\Gifts;

use Forumwright\Groups\Groups;
use Forumwright\Models\Group;
use Forumwright\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class GroupGift extends Gift
{
    public function __construct(private readonly Groups $groups) {}

    public function key(): string
    {
        return 'group';
    }

    public function name(): string
    {
        return __('forumwright::gifts.group');
    }

    public function choices(User $by): array
    {
        return Group::query()->whereNull('course_id')->orderBy('name')->limit(500)->pluck('name', 'id')->mapWithKeys(fn ($name, $id) => [(string) $id => (string) $name])->all();
    }

    public function give(User $to, string $what, User $by): bool
    {
        $group = Group::query()->find((int) $what) ?? throw new RuntimeException(__('forumwright::gifts.group_gone'));
        if ($group->course_id !== null) { // the course decides who's in it
            throw new RuntimeException(__('forumwright::gifts.group_course'));
        }
        if ($this->in($to, $group)) {
            return false;
        }
        if (! $this->groups->admit($to, $group)) { // kept out
            throw new RuntimeException(__('forumwright::gifts.group_refused', ['group' => $group->name]));
        }

        return true;
    }

    public function takeBack(User $from, string $what, ?User $by): void
    {
        $group = Group::query()->find((int) $what);
        if ($group !== null && $group->course_id === null) {
            $this->groups->expel($from, $group);
        }
    }

    private function in(User $user, Group $group): bool
    {
        return DB::table('group_members')->where('group_id', $group->id)->where('user_id', $user->id)->where('state', 'active')->exists();
    }
}
