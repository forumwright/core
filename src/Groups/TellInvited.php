<?php

namespace Forumwright\Groups;

use Forumwright\Mail\GroupInvitation;
use Forumwright\Mail\WaitsForHost;
use Forumwright\Models\Group;
use Forumwright\Models\MemberNotification;
use Forumwright\Models\User;
use Forumwright\Notifications\Preferences;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/** The email of an invitation, for whoever gets emails right away; for the others it's a line in their daily or weekly one. */
final class TellInvited implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, WaitsForHost;

    public function __construct(public readonly int $groupId, public readonly int $userId) {}

    public function handle(Invites $invites): void
    {
        $user = User::query()->find($this->userId);
        $group = Group::query()->find($this->groupId);
        if ($user === null || $group === null || $user->notify_digest !== 'instant' || ! Preferences::waitsForEmail($user, Invites::KIND) || $user->isSuspended() || ($invite = $invites->open($user, $group)) === null) {
            return; // answered or taken back by now, or not by email
        }
        // Their line in the bell knows whether it was emailed: no line (they muted whoever invites them), no email.
        $line = MemberNotification::query()->where('user_id', $user->id)->where('kind', Invites::KIND)->where('detail', (string) $group->id);
        if ((clone $line)->whereNull('emailed_at')->whereNull('read_at')->update(['emailed_at' => now()]) === 0) {
            return;
        }
        try {
            Mail::to($user->email, $user->display_name)->send(new GroupInvitation($user, $group, $invite));
        } catch (TransportExceptionInterface $e) {
            $line->update(['emailed_at' => null]); // it didn't leave: the next try may
            throw $e;
        }
    }
}
