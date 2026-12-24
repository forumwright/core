<?php

namespace Forumwright\Access;

use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Illuminate\Database\ConnectionInterface;

/**
 * Trust levels 0–4 hand out roles automatically (a role's trust range). For now level 1 is earned by a
 * confirmed email plus time since joining; reading and posting requirements join when threads exist
 * (weeks 3–5), and levels 2+ are set by staff until then. A locked level never moves by itself.
 */
final class TrustLevels
{
    public const MAX = 4;

    public function __construct(private readonly ConnectionInterface $db, private readonly Settings $settings, private readonly AuditLog $log) {}

    /** Hours a confirmed member waits before level 1. */
    public function hoursForLevelOne(): int
    {
        return max(0, (int) $this->settings->get('trust.level1_hours', 24));
    }

    /** Promote everyone who has earned level 1. Returns how many moved. Runs hourly and on sign-in. */
    public function promoteDue(): int
    {
        $cutoff = now()->subHours($this->hoursForLevelOne());

        return $this->db->table('users')
            ->where('trust_level', 0)->where('trust_locked', false)->whereNull('fed_remote_actor_id') // people from other networks don't rise: a moderator's yes is what counts for them
            ->whereNotNull('email_verified_at')->whereNull('awaiting_approval_at')
            ->whereNull('suspended_at')->whereNull('anonymized_at')
            ->where('created_at', '<=', $cutoff)
            ->update(['trust_level' => 1]);
    }

    /**
     * What's left before level 1, for the member console.
     *
     * @return list<array{label: string, done: float, goal: float, unit: string}>
     */
    public function progressToOne(User $user): array
    {
        $hours = $this->hoursForLevelOne();
        $since = $user->created_at ? min($hours, (int) $user->created_at->diffInHours(now())) : 0;

        return [
            ['label' => __('forumwright::access.trust_confirm_email'), 'done' => $user->email_verified_at ? 1 : 0, 'goal' => 1, 'unit' => ''],
            ['label' => __('forumwright::access.trust_wait', ['hours' => $hours]), 'done' => $since, 'goal' => max(1, $hours), 'unit' => 'h'],
        ];
    }

    public function set(User $actor, User $member, int $level, bool $lock): void
    {
        $level = max(0, min(self::MAX, $level));
        $member->forceFill(['trust_level' => $level, 'trust_locked' => $lock])->save();
        $this->log->record($actor, 'member.trust', 'user', $member->id, ['level' => $level, 'locked' => $lock]);
    }
}
