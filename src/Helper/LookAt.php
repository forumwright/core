<?php

namespace Forumwright\Helper;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Looks at one new post. Never tried twice by the queue: a call may have been paid for. The sweep finds what got stuck. */
final class LookAt implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 90;

    public function __construct(public readonly int $look) {}

    public function handle(Helper $helper): void
    {
        $helper->look($this->look);
    }
}
