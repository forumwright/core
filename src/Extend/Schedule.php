<?php

namespace Forumwright\Extend;

use Forumwright\Extensions\Extension;
use Forumwright\Support\WhenMade;
use Illuminate\Console\Scheduling\Schedule as Scheduler;
use Illuminate\Contracts\Foundation\Application;

/**
 * Scheduled work: (new Schedule)->add(fn (Scheduler $s) => $s->job(new PingUnanswered)->hourly()).
 * Runs from cron, or from the web-cron fallback on hosts without one.
 */
final class Schedule extends BaseExtender
{
    /** @var list<\Closure> */
    private array $definitions = [];

    public function add(\Closure $define): self
    {
        $this->definitions[] = $define;

        return $this;
    }

    public function boot(Application $app, Extension $extension): void
    {
        WhenMade::tell($app, Scheduler::class, function (Scheduler $schedule) {
            foreach ($this->definitions as $define) {
                $define($schedule);
            }
        });
    }
}
