<?php

namespace Forumwright\Helper;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** The one call that shows whether a key works. The key isn't in the job. */
final class TryKey implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 40;

    public function handle(KeyTrial $trial): void
    {
        $trial->run();
    }
}
