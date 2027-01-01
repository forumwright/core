<?php

namespace Forumwright\Console;

use Forumwright\Access\WayIn;
use Illuminate\Console\Command;

/**
 * Sessions hold the sign-in IP address. Laravel only removes expired ones by chance (a "lottery" on some
 * requests), so a quiet site could keep IPs for months. This removes every session older than the session
 * lifetime, daily: an IP is kept no longer than that (and never more than 90 days).
 */
final class PruneSessions extends Command
{
    public const MAX_DAYS = 90;

    protected $signature = 'forumwright:prune-sessions';

    protected $description = 'Delete expired sessions and the IP addresses they hold';

    public function handle(): int
    {
        $minutes = min((int) config('session.lifetime', 120), self::MAX_DAYS * 24 * 60);
        $removed = WayIn::sessions()
            ->where('last_activity', '<', now()->subMinutes($minutes)->getTimestamp())
            ->delete();
        $this->info("{$removed} expired sessions removed.");

        return self::SUCCESS;
    }
}
