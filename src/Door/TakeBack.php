<?php

namespace Forumwright\Door;

use Forumwright\Federation\RecallPosts;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

/** The owner closed the community for good and asked for what's on other networks to be deleted: ten minutes later, unless they changed their mind. */
final class TakeBack implements ShouldQueue
{
    use Dispatchable, Queueable;

    public function handle(Door $door): void
    {
        if ($door->takesBack()) {
            RecallPosts::soon(); // and every hour after that, so a job that got lost is only later
        }
    }
}
