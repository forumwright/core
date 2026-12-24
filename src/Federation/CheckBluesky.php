<?php

namespace Forumwright\Federation;

use Forumwright\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Looks a bridged account up on Bluesky (owner 0: the community), so the page that asked shows it next time. */
final class CheckBluesky implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(public readonly int $ownerId, public readonly bool $ask = false) {}

    public function handle(BlueskyStatus $status): void
    {
        $user = $this->ask ? User::query()->find($this->ownerId) : null;
        $user === null ? $status->check($this->ownerId) : $status->checkOrAsk($user);
    }
}
