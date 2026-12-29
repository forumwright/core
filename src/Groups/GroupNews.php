<?php

namespace Forumwright\Groups;

use Forumwright\Live\Live;
use Forumwright\Models\Group;
use Forumwright\Models\GroupMember;
use Forumwright\Models\MemberNotification;
use Forumwright\Models\User;
use Forumwright\Notifications\Notifier;
use Forumwright\Notifications\Preferences;
use Illuminate\Database\Eloquent\Builder;

/**
 * Notifications about being in a group. One kind, so one line in the settings; "detail" says which group and what
 * happened ("12:ask"). A line about requests keeps no number: Inbox counts the ones that wait when it's shown, and it
 * goes for everybody once none do.
 */
final class GroupNews
{
    public const KIND = 'group';

    /** What happened: people ask to join; you're in; you aren't; you run it now; you were taken out; somebody you invited came. */
    public const WHAT = ['ask', 'in', 'no', 'now_owner', 'now_moderator', 'out', 'came'];

    public function __construct(private readonly Notifier $notifier, private readonly Live $live) {}

    /** For those who run the group, one line however many ask. From TellOfRequest, in the queue. */
    public function asked(Group $group, User $who): void
    {
        $staff = User::query()->whereIn('id', GroupMember::query()->select('user_id')->where('group_id', $group->id)->where('state', 'active')
            ->whereIn('role', [GroupMember::OWNER, GroupMember::MODERATOR]))->get();
        foreach ($staff as $to) {
            $this->lines($group->id, 'ask')->where('user_id', $to->id)->whereNotNull('read_at')->delete(); // it's new again
            $this->notifier->notify($to, self::KIND, $who, detail: $group->id.':ask');
        }
    }

    /** A request was answered or taken back. When it was the last, there's nothing left to do for anyone. */
    public function settled(int $groupId): void
    {
        if (GroupMember::query()->where('group_id', $groupId)->where('state', 'pending')->exists()) {
            return;
        }
        $who = $this->lines($groupId, 'ask')->pluck('user_id')->all();
        $this->lines($groupId, 'ask')->delete();
        foreach ($who as $id) {
            $this->live->user((int) $id);
        }
    }

    /** They don't run this group anymore: requests aren't theirs to answer. */
    public function stoodDown(User $user, Group $group): void
    {
        if ($this->lines($group->id, 'ask')->where('user_id', $user->id)->delete() > 0) {
            $this->live->user($user->id);
        }
    }

    /** @param 'now_owner'|'now_moderator' $what */
    public function role(User $to, Group $group, User $by, string $what): void
    {
        $this->notifier->notify($to, self::KIND, $by, detail: $group->id.':'.$what);
    }

    /**
     * What was decided about them, without who decided it. It replaces what was decided before.
     *
     * @param  'in'|'no'|'out'  $what
     * @param  bool  $say  false: they've been told already, and only what was decided before goes
     */
    public function decided(User $to, Group $group, string $what, bool $say = true): void
    {
        $this->lines($group->id, 'in', 'no', 'out')->where('user_id', $to->id)->delete();
        if ($say && $to->anonymized_at === null && ! $to->isSuspended() && Preferences::wants($to, self::KIND)) {
            $this->notifier->tell($to->id, self::KIND, $group->id.':'.$what);
        }
    }

    /** They're erasing their account: what they asked for goes, and the lines about it. */
    public function forget(User $user): void
    {
        $asked = GroupMember::query()->where('user_id', $user->id)->where('state', 'pending')->pluck('group_id')->all();
        GroupMember::query()->where('user_id', $user->id)->where('state', 'pending')->delete();
        foreach ($asked as $id) {
            $this->settled((int) $id);
        }
    }

    /** @return Builder<MemberNotification> */
    private function lines(int $groupId, string ...$what): Builder
    {
        return MemberNotification::query()->where('kind', self::KIND)->whereIn('detail', array_map(fn (string $w): string => $groupId.':'.$w, $what));
    }
}
