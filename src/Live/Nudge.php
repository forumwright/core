<?php

namespace Forumwright\Live;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * "Something changed here, ask now." It carries nothing: what anyone sees always comes from the live endpoint,
 * checked for them. Sent from the queue once the change is saved, so posting never waits on (or fails because of) the WebSocket server.
 */
final class Nudge implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable;

    /** @param list<Channel> $channels */
    public function __construct(public readonly array $channels) {}

    /** @return list<Channel> */
    public function broadcastOn(): array
    {
        return $this->channels;
    }

    public function broadcastAs(): string
    {
        return 'nudge';
    }

    /** @return array<string, never> */
    public function broadcastWith(): array
    {
        return [];
    }
}
