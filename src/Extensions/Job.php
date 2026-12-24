<?php

namespace Forumwright\Extensions;

use Illuminate\Http\Request;

/**
 * The one change in progress, kept in a file so it survives anything: a killed PHP, a closed browser, a database being
 * restored. Its phases, one request each: resolve, fetch (repeated), autoload, try, apply, check, then done or failed.
 * "undo" is where a failure goes first.
 */
final class Job
{
    public const PATH = 'forumwright/extensions/next';

    /** The private phases: this request alone runs the new set, everyone else still has the old one. */
    private const PRIVATE = ['try', 'apply'];

    /** @var resource|null */
    private static $lock = null;

    public static function dir(): string
    {
        return storage_path('app/private/extensions');
    }

    /** @return array<string, mixed> */
    public static function read(): array
    {
        /** @var array<string, mixed> */
        return Disk::read(self::dir().'/job.json');
    }

    /** @param array<string, mixed> $job */
    public static function save(array $job): void
    {
        $active = self::active($job);
        if ($active && ! is_file(self::marker())) {
            @touch(self::marker());
        }
        Disk::put(self::dir().'/job.json', $job);
        if (! $active) {
            @unlink(self::marker());
        }
    }

    /** There while a change isn't over, so every other request finds out with one look that there's nothing to do. */
    public static function marker(): string
    {
        return self::dir().'/unfinished';
    }

    /** There once visitors could use the site after a change of the database began. */
    public static function opened(): string
    {
        return self::dir().'/opened';
    }

    /** Called as a request starts, while a change isn't over: before it can write anything. */
    public static function noteVisitor(bool $closed, ?Request $request): void
    {
        if (! $closed && ! is_file(self::opened()) && (self::read()['migrating'] ?? false) && ($request === null || trim($request->getPathInfo(), '/') !== self::PATH)) {
            @touch(self::opened());
        }
    }

    /** Touched every minute by the cron job while a change isn't over: whether there is one that can do the long work. */
    public static function cron(): string
    {
        return self::dir().'/cron';
    }

    /**
     * Putting a big database back takes minutes, and many servers stop a page after 30 seconds. Twice cut off, pages leave it
     * to the cron job, which nobody stops. They'd start it over and over, and with an owner watching the cron job never got in.
     *
     * @param  array<string, mixed>  $job
     */
    public static function forCron(array $job): bool
    {
        clearstatcache();

        return ($job['phase'] ?? null) === 'undo' && (int) ($job['attempts']['undo'] ?? 0) >= 2 && time() - (int) @filemtime(self::cron()) < 180;
    }

    /** @param array<string, mixed>|null $job */
    public static function active(?array $job = null): bool
    {
        return in_array(($job ?? self::read())['phase'] ?? null, ['resolve', 'fetch', 'autoload', 'try', 'apply', 'check', 'undo'], true);
    }

    public static function allows(string $token): bool
    {
        $hash = (string) (self::read()['token'] ?? '');

        return $token !== '' && $hash !== '' && hash_equals($hash, hash('sha256', $token));
    }

    /**
     * How this request starts extensions: "try" runs the job's new set, "none" starts none (building and undoing must work
     * when one is broken), null is everyone else.
     */
    public static function mode(Request $request): ?string
    {
        if (! $request->isMethod('POST') || trim($request->getPathInfo(), '/') !== self::PATH || ! self::allows((string) $request->input('token'))) {
            return null;
        }
        $phase = self::read()['phase'] ?? null;

        return match (true) {
            is_file(self::crashFile(true)) => 'none', // the last try ended PHP itself: don't start it again
            in_array($phase, self::PRIVATE, true) => 'try',
            $phase === 'check' => null,
            default => 'none',
        };
    }

    /** One step at a time, whoever asks. The system lets go of it if PHP is killed. */
    public static function lock(): bool
    {
        Disk::folder(self::dir());
        $handle = @fopen(self::dir().'/lock', 'c');
        if ($handle === false) {
            return true; // can't lock here at all: writing the job fails next, and says why
        }
        if (! flock($handle, LOCK_EX | LOCK_NB, $taken) && $taken) {
            fclose($handle);

            return false;
        }
        self::$lock = $handle;

        return true;
    }

    public static function unlock(): void
    {
        if (self::$lock !== null) {
            flock(self::$lock, LOCK_UN);
            fclose(self::$lock);
            self::$lock = null;
        }
    }

    /**
     * Seconds since the job last moved.
     *
     * @phpstan-impure
     */
    public static function idle(): int
    {
        clearstatcache();

        return time() - (int) @filemtime(self::dir().'/job.json');
    }

    /** Some errors end PHP and can't be caught. Which extension was starting is noted here for the next request. */
    public static function crashFile(bool $trying): string
    {
        return self::dir().($trying ? '/try-crash.json' : '/crash.json');
    }
}
