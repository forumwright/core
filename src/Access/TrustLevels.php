<?php

namespace Forumwright\Access;

use Forumwright\Models\Role;
use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;

/**
 * Trust levels 0–4 hand out roles automatically (a role's trust range). For now level 1 is earned by a
 * confirmed email plus time since joining; reading and posting requirements join when threads exist
 * (weeks 3–5), and levels 2+ are set by staff until then. A locked level never moves by itself.
 */
final class TrustLevels
{
    public const MAX = 4;

    public function __construct(private readonly ConnectionInterface $db, private readonly Settings $settings, private readonly AuditLog $log, private readonly AccessResolver $access) {}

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

    /** Whole hours until they get there, never less than one: whoever is due moves up on the hour (promoteDue()). */
    public function hoursToLevelOne(User $user): int
    {
        return max(1, (int) ceil(now()->diffInHours(($user->created_at ?? now())->copy()->addHours($this->hoursForLevelOne()))));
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

    /**
     * A level hands out the roles that come with it, and takes away those of the level before: like giving and taking any other
     * role, nobody does that with one that allows, or keeps people from, what they can't do themselves.
     *
     * @throws AuthorizationException
     */
    public function set(User $actor, User $member, int $level, bool $lock): void
    {
        $level = max(0, min(self::MAX, $level));
        foreach ($this->access->roles() as $role) {
            $has = fn (int $at): bool => $role->auto === Role::AUTO_TRUST && $at >= (int) $role->trust_min && ($role->trust_max === null || $at <= $role->trust_max);
            if ($has($level) === $has((int) $member->trust_level)) {
                continue;
            }
            $beyond = $this->access->beyond($actor, $role, taking: ! $has($level));
            if ($beyond !== []) {
                $list = implode(', ', array_map(mb_strtolower(...), array_slice($beyond, 0, 4))).(count($beyond) > 4 ? '…' : '');
                throw new AuthorizationException(__($has($level) ? 'forumwright::access.role_beyond' : 'forumwright::access.role_beyond_taking', ['role' => $role->name, 'list' => $list]));
            }
        }
        $member->forceFill(['trust_level' => $level, 'trust_locked' => $lock])->save();
        $this->log->record($actor, 'member.trust', 'user', $member->id, ['level' => $level, 'locked' => $lock]);
    }
}
