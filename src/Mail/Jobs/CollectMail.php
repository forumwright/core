<?php

namespace Forumwright\Mail\Jobs;

use Forumwright\Mail\Inbound\Collector;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Look for mail now, not at the next minute. */
final class CollectMail implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $uniqueFor = 120;

    public function handle(Collector $collector): void
    {
        $collector->run();
    }
}
