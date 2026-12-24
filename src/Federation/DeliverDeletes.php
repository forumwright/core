<?php

namespace Forumwright\Federation;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Asks one server to delete a handful of notes, one after another. When it doesn't answer, the rest wait for the
 * next round instead of each running into the same timeout.
 */
final class DeliverDeletes implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** Seconds before each further round. */
    private const WAITS = [60, 300, 1800, 7200, 21600];

    /** A worker killed halfway starts over: asking twice does no harm, a lost Delete can't be made up for. */
    public int $tries = 5;

    public int $backoff = 60;

    public int $timeout = 55;

    /** @param list<array{0: string, 1: int, 2: int, 3: int|null}> $notes type, id, author, and the group that passes the Delete on (0: the community) */
    public function __construct(public readonly string $inbox, public readonly array $notes, public readonly int $round = 0) {}

    public function handle(Remote $remote, Documents $docs): void
    {
        $until = now()->addSeconds(Deliver::SECONDS);
        $failed = [];
        $inARow = 0;
        foreach ($this->notes as $i => $note) {
            if (now()->gt($until)) {
                $rest = array_slice($this->notes, $i);
                $inARow === 0 ? self::dispatch($this->inbox, $rest, $this->round) : $failed = [...$failed, ...$rest]; // it didn't answer: not once more for each of them
                break;
            }
            [$type, $id, $author, $group] = $note;
            $delete = $docs->deleteNote($type, $id, $author);
            $status = $group === null
                ? $remote->deliver(['user', $author], $this->inbox, $delete)
                : $remote->deliver([$group === 0 ? 'site' : 'group', $group], $this->inbox, $docs->announceAs($group, $delete));
            if (in_array($status, [401, 403], true)) {
                $failed[] = $note; // it couldn't check the signature this time (its copy of the key may be stale)
            } elseif ($status === 0 || $status === 429 || $status >= 500) {
                $failed[] = $note;
                if (++$inARow === 2) { // it's the server, not this note
                    $failed = [...$failed, ...array_slice($this->notes, $i + 1)];
                    break;
                }
            } else {
                $inARow = 0;
            }
        }
        if ($failed !== [] && $this->round < count(self::WAITS)) {
            self::dispatch($this->inbox, $failed, $this->round + 1)->delay(now()->addSeconds(self::WAITS[$this->round]));
        }
    }
}
