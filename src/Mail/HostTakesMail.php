<?php

namespace Forumwright\Mail;

use Closure;
use Illuminate\Queue\Jobs\SyncJob;

/**
 * Around a queued job that sends an email: while the mail server says "not now", or an email about somebody's account waits, the job
 * goes back into the queue without using up a try. See WaitsForHost.
 */
final class HostTakesMail
{
    public function handle(object $job, Closure $next): void
    {
        self::through($job, fn () => $next($job));
    }

    /** @return bool whether it went through; if not, the job is back in the queue */
    public static function through(object $job, Closure $send): bool
    {
        $queued = $job->job ?? null;
        if ($queued === null || $queued instanceof SyncJob) {
            $send(); // nowhere to go back to

            return true;
        }
        $delivery = app(Delivery::class);
        if (! $delivery->resting() && ! app(Owed::class)->first() && $delivery->leaves($send)) {
            return true;
        }
        $queued->release($delivery->restsFor() + random_int(0, 60)); // not all in the same second

        return false;
    }
}
