<?php

namespace Forumwright\Groups;

use Forumwright\Models\Group;
use Forumwright\Models\GroupMember;
use Forumwright\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

/** Tells those who run a group that somebody asks to join. In the queue: a group can have many moderators. */
final class TellOfRequest implements ShouldQueue
{
    use Dispatchable, Queueable;

    public function __construct(public readonly int $groupId, public readonly int $userId) {}

    public function handle(GroupNews $news): void
    {
        $group = Group::query()->find($this->groupId);
        $who = User::query()->find($this->userId);
        // Answered or taken back by now: nothing to tell.
        if ($group !== null && $who !== null && GroupMember::query()->where('group_id', $group->id)->where('user_id', $who->id)->where('state', 'pending')->exists()) {
            $news->asked($group, $who);
        }
    }
}
