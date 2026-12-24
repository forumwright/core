<?php

namespace Forumwright\Access;

use Forumwright\Models\User;
use Forumwright\Settings\Settings;

/** "Needs approval": new sign-ups held for a moderator when the site asks for it (and, later, when the spam check is unsure). */
final class Approvals
{
    public function __construct(private readonly Settings $settings, private readonly AuditLog $log, private readonly AccessResolver $access) {}

    /** May anyone create an account right now? */
    public function signUpsOpen(): bool
    {
        return (bool) $this->settings->get('registration.open', config('forumwright.registration_open'));
    }

    public function requiredForNewMembers(): bool
    {
        return $this->settings->get('registration.approval', 'none') === 'all';
    }

    public function hold(User $user, string $why): void
    {
        $user->forceFill(['awaiting_approval_at' => now()])->save();
        $this->log->record(null, 'member.held', 'user', $user->id, ['why' => $why]);
        $this->access->flush();
    }

    public function approve(User $actor, User $user): void
    {
        $user->forceFill(['awaiting_approval_at' => null])->save();
        $this->log->record($actor, 'member.approve', 'user', $user->id);
        $this->access->flush();
    }
}
