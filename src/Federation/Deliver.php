<?php

namespace Forumwright\Federation;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Delivers one signed activity to a few inboxes; a server that's down is tried again later (backing off). Many that
 * don't answer take longer than a job may: after a while the rest go into a job of their own.
 */
final class Deliver implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** Rounds in all: now, then after 1 minute, 5 minutes, 30 minutes, 2 hours and 6 hours. */
    private const WAITS = [60, 300, 1800, 7200, 21600];

    /** After this long nobody else is asked: with one that doesn't answer (16 seconds) it's still under the 30 a shared host allows. */
    public const SECONDS = 10;

    /** A worker killed halfway starts over: servers know an activity by its id, so twice does no harm. */
    public int $tries = 5;

    public int $backoff = 60;

    public int $timeout = 55;

    /**
     * @param  array{0: string, 1: int}  $owner
     * @param  list<string>  $inboxes
     * @param  array<string, mixed>  $activity
     */
    public function __construct(public readonly array $owner, public readonly array $inboxes, public readonly array $activity, public readonly int $round = 0) {}

    public function handle(Remote $remote, Bluesky $bluesky, BlueskyStatus $bridged, Publisher $publisher): void
    {
        // A retry can come hours later: by then it may have been taken down, or not be public any more.
        if ($publisher->outdated($this->activity)) {
            return;
        }
        $until = now()->addSeconds(self::SECONDS);
        $failed = [];
        foreach ($this->inboxes as $i => $inbox) {
            if (now()->gt($until)) {
                self::dispatch($this->owner, array_slice($this->inboxes, $i), $this->activity, $this->round);
                break;
            }
            $status = $remote->deliver($this->owner, $inbox, $this->activity);
            if ($this->owner[0] === 'site' && $status >= 200 && $status < 300 && $inbox === $bluesky->inbox()) {
                $bridged->reached($this->activity);
            }
            // 4xx (other than 429) won't get better: drop it. No answer, 429 or 5xx: try again later.
            if ($status === 0 || $status === 429 || $status >= 500) {
                $failed[] = $inbox;
            }
        }
        if ($failed !== [] && $this->round < count(self::WAITS)) {
            self::dispatch($this->owner, $failed, $this->activity, $this->round + 1)->delay(now()->addSeconds(self::WAITS[$this->round]));
        }
    }
}
