<?php

namespace Forumwright\Privacy;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Goes on with an erased account's files, posts and other servers, 40 seconds at a time. */
final class FinishErase implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 120;

    public int $uniqueFor = 600;

    public function __construct(public readonly int $erasure) {}

    public function uniqueId(): string
    {
        return (string) $this->erasure;
    }

    public function handle(Erasures $erasures): void
    {
        if (! $erasures->work($this->erasure, 40) && $erasures->isDue($this->erasure)) {
            self::dispatch($this->erasure); // a lot of posts: straight on
        }
    }
}
