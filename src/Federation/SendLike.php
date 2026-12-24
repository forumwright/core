<?php

namespace Forumwright\Federation;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** One like, or its undoing, a little after the first reaction: many at once, or a change of mind, make one request at most. */
final class SendLike implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public const WAIT = 20;

    public int $tries = 3;

    public int $uniqueFor = 3600;

    public function __construct(public readonly string $type, public readonly int $id) {}

    public function uniqueId(): string
    {
        return $this->type.$this->id;
    }

    public function handle(Likes $likes): void
    {
        $likes->settle($this->type, $this->id);
    }
}
