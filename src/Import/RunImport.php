<?php

namespace Forumwright\Import;

use Illuminate\Bus\Queueable;
use Illuminate\Bus\UniqueLock;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * The import, in the background: about 40 seconds of batches, then it queues itself again, until it's done. Unique only until
 * it starts: while it's at work it has to be able to queue the next one.
 */
final class RunImport implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 120;

    /** A try ends early only when PHP dies in it: the next one goes past the post it died on (ForumImporter::text()). */
    public int $tries = 8;

    public int $uniqueFor = 3600;

    public int $seconds = 40;

    /**
     * One import at work at a time, from here or the command line: two would bring every post twice. The system lets go of
     * it when PHP ends, however it ends. Null when another one has it.
     *
     * @return resource|null
     */
    public static function lock()
    {
        $lock = @fopen(storage_path('framework/cache/forumwright-import.lock'), 'c');

        return $lock !== false && flock($lock, LOCK_EX | LOCK_NB) ? $lock : null;
    }

    /** Whether an import that says it's running isn't: nothing came over for five minutes, and nobody is at work on it. */
    public static function stalled(): bool
    {
        $status = ForumImporter::status();
        if (! isset($status['started_at']) || isset($status['error']) || ($status['stage'] ?? '') === 'done'
            || (int) ($status['at'] ?? strtotime((string) $status['started_at'])) > now()->getTimestamp() - 300 || ! $lock = self::lock()) {
            return false;
        }
        fclose($lock);

        return true;
    }

    /** Queue it from the page. A run that PHP was killed in leaves its "only one of me" behind, in older versions for good. */
    public static function begin(): void
    {
        (new UniqueLock(app(Repository::class)))->release(new self);
        self::dispatch();
    }

    public function handle(ImportSource $source): void
    {
        if (! $lock = self::lock()) {
            $this->release(120); // in case the one at work dies; when it doesn't, there's nothing left to do then

            return;
        }
        try {
            $importer = $source->importer();
            $until = microtime(true) + $this->seconds;
            do {
                if (! $importer->step()) {
                    return;
                }
            } while (microtime(true) < $until);
        } catch (Throwable $e) {
            report($e);
            $status = ForumImporter::status();
            $status['error'] = mb_substr($e->getMessage(), 0, 300);
            Cache::forever(ForumImporter::STATUS, $status);

            return;
        } finally {
            fclose($lock);
        }
        $next = new self;
        $next->seconds = $this->seconds;
        dispatch($next);
    }
}
