<?php

namespace Forumwright\Http\Middleware;

use Closure;
use Forumwright\Support\Release;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/** Newer code than database, because Composer's scripts didn't run: a calm page that says what to do, not an error on every click. */
final class WaitForDatabase
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Release::settled()) {
            return $next($request);
        }
        // Once a minute, however many are waiting: the first one with the lock says it.
        $said = storage_path('framework/forumwright-waits');
        $lock = @fopen($said, 'c+');
        if ($lock !== false && flock($lock, LOCK_EX | LOCK_NB) && time() - (int) stream_get_contents($lock) >= 60) {
            rewind($lock);
            fwrite($lock, (string) time());
            Log::warning('The code is newer than the database. The cron job brings it up to date, or run: php artisan forumwright:after-update');
        }
        if ($lock !== false) {
            fclose($lock);
        }

        return response()->view('errors.503', ['afterUpdate' => true], 503)->header('Retry-After', '30');
    }
}
