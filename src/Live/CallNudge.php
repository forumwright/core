<?php

namespace Forumwright\Live;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * "Someone is calling, or your call changed: ask now." Empty like Nudge, but sent at once instead of from the queue (on a
 * host whose queue runs from cron, a minute is longer than a phone rings), and the page doesn't wait before asking.
 */
final class CallNudge implements ShouldBroadcastNow
{
    /** @param list<Channel> $channels */
    public function __construct(public readonly array $channels) {}

    /** @return list<Channel> */
    public function broadcastOn(): array
    {
        return $this->channels;
    }

    public function broadcastAs(): string
    {
        return 'call';
    }

    /** @return array<string, never> */
    public function broadcastWith(): array
    {
        return [];
    }
}
