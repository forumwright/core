<?php

namespace Forumwright\Access;

use Forumwright\Door\Door;
use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/** "Needs approval": new sign-ups held for a moderator when the site asks for it (and, later, when the spam check is unsure). */
final class Approvals
{
    /** What the log calls a yes. */
    public const YES = ['member.approve', 'member.paid'];

    public function __construct(private readonly Settings $settings, private readonly AuditLog $log, private readonly AccessResolver $access, private readonly Door $door) {}

    /** May anyone create an account right now? */
    public function signUpsOpen(): bool
    {
        return ! $this->door->waiting() && (bool) $this->settings->get('registration.open', config('forumwright.registration_open'));
    }

    public function requiredForNewMembers(): bool
    {
        return $this->door->supposedAsk() ?? $this->settings->get('registration.approval', 'none') === 'all';
    }

    public function hold(User $user, string $why): void
    {
        $user->forceFill(['awaiting_approval_at' => now()])->save();
        $this->log->record(null, 'member.held', 'user', $user->id, ['why' => $why]);
        $this->access->flush();
    }

    /**
     * Somebody bought something in a closed community: that's the yes, nobody has to say it as well. A refund later doesn't
     * throw them out by itself, the team decides that.
     */
    public function paid(User $user, string $for): void
    {
        if ($user->awaiting_approval_at === null || $user->anonymized_at !== null || ! $this->door->closed()) {
            return;
        }
        $this->letIn($user, fn () => $this->log->record(null, 'member.paid', 'user', $user->id, ['for' => $for]));
    }

    /**
     * Whoever was let in by paying and takes that money back themselves within a day waits for the team's yes again:
     * a closed community's door doesn't open for a payment that's undone the same minute. Later than a day, the team decides.
     */
    public function tookItBack(User $user): void
    {
        if ($user->awaiting_approval_at !== null || $user->anonymized_at !== null || ! $this->door->closed()
            || DB::table('audit_log')->where('action', 'member.paid')->where('subject_type', 'user')->where('subject_id', $user->id)->where('created_at', '>', now()->subDay())->doesntExist()) {
            return;
        }
        $user->forceFill(['awaiting_approval_at' => now()])->save();
        $this->log->record(null, 'member.waits_again', 'user', $user->id);
        $this->access->flush();
    }

    /** @throws AuthorizationException they were turned away, perhaps a moment ago by somebody else */
    public function approve(User $actor, User $user, ?string $note = null): void
    {
        $this->letIn($user, fn () => $this->log->record($actor, 'member.approve', 'user', $user->id, array_filter(['note' => $note])), byHand: true);
    }

    /** Once, also when two people press at the same time: only one of them finds somebody who's waiting. */
    private function letIn(User $user, \Closure $log, bool $byHand = false): void
    {
        DB::transaction(function () use ($user, $log, $byHand): void {
            $waiting = User::query()->whereNotNull('awaiting_approval_at')->lockForUpdate()->find($user->id);
            if ($waiting === null) {
                return;
            }
            if ($byHand && ! $waiting->isWaiting()) {
                throw new AuthorizationException(__('forumwright::moderation.was_turned_away'));
            }
            $waiting->forceFill(['awaiting_approval_at' => null])->save();
            $log();
            if ($waiting->hasVerifiedEmail()) { // otherwise as soon as they've confirmed it: TellLetIn::confirmed()
                TellLetIn::dispatch($waiting->id)->afterCommit();
            }
        });
        $user->forceFill(['awaiting_approval_at' => null])->syncOriginalAttribute('awaiting_approval_at');
        $this->access->flush();
    }
}
