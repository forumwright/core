<?php

namespace Forumwright\Update;

use Forumwright\Backup\Backups;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Step 3 of an update, answered by the NEW code. Anything but {"ok": true} makes the runner roll back.
 *
 * On a big community the database step takes minutes, and many hosts give up on an answer that stays silent for one.
 * So the answer starts at once and gets a space every few seconds (JSON may start with spaces), and the step
 * goes on to its end even if the browser is gone.
 */
final class FinishController
{
    /** Seconds between two signs of life. */
    private const BEAT = 3;

    /** Wrong tokens from one address in a minute. */
    private const WRONG = 10;

    /** Whether the step came to an end, good or bad, instead of PHP being cut off. */
    private bool $answered = false;

    public function __invoke(Request $request): JsonResponse|StreamedResponse
    {
        $token = (string) $request->input('token', '');
        $who = 'forumwright-finish:'.$request->ip();
        if ($this->wrongTries()?->tooManyAttempts($who, self::WRONG)) {
            return response()->json(['ok' => false, 'busy' => false, 'message' => 'Too many tries. Wait a minute.'], 429);
        }
        try {
            Updater::expects($token);
        } catch (Throwable $e) {
            $this->wrongTries()?->hit($who);

            return response()->json($this->failed($e), 500);
        }

        return response()->stream(function () use ($token): void {
            if (function_exists('ignore_user_abort')) { // some hosts switch it off
                ignore_user_abort(true);
            }
            register_shutdown_function(function (): void {
                if (! $this->answered) {
                    Updater::stopped(); // PHP was cut off: said in the state, so nobody waits for it
                }
            });
            $this->beat();
            $last = time();
            DB::listen(function () use (&$last): void {
                if (time() - $last >= self::BEAT) {
                    $last = time();
                    $this->beat();
                }
            });
            try {
                $answer = ['ok' => true, 'version' => Updater::finish($token)['version']];
            } catch (Throwable $e) {
                $answer = $this->failed($e);
            }
            $this->answered = true;
            echo json_encode($answer, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        }, 200, ['Content-Type' => 'application/json', 'Cache-Control' => 'no-store', 'X-Accel-Buffering' => 'no']);
    }

    /** Wrong tokens, counted in a file: the database may be the very thing being put back. Null when there's no room to count. */
    private function wrongTries(): ?RateLimiter
    {
        $files = Cache::build(['driver' => 'file', 'path' => storage_path('framework/cache/data')]);
        try {
            return $files->put('forumwright-finish-counts', 1, 60) ? new RateLimiter($files) : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function beat(): void
    {
        Updater::alive();
        echo ' ';
        if (ob_get_level() > 0) {
            @ob_flush();
        }
        flush();
    }

    /** @return array{ok: false, busy: bool, message: string} */
    private function failed(Throwable $e): array
    {
        try {
            report($e);
        } catch (Throwable) {
            // A full disk has no room for the log either.
        }
        if (function_exists('opcache_reset')) {
            @opcache_reset(); // the old files come back now: PHP mustn't keep running the new ones from memory
        }

        return ['ok' => false, 'busy' => $e instanceof StillAtWork, 'message' => Backups::plainly($e)];
    }
}
