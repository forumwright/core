<?php

namespace Forumwright\Federation;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** An answer's turn to go to Bluesky through the community's account: with the words it has by now, or not at all. */
final class SendBlueskyAnswer implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public function __construct(public readonly int $replyId) {}

    public function handle(BlueskyAnswers $answers): void
    {
        $answers->send($this->replyId);
    }
}
