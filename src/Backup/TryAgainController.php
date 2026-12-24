<?php

namespace Forumwright\Backup;

use Forumwright\Support\TimeLimit;
use Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance;
use Illuminate\Http\RedirectResponse;
use Throwable;

/**
 * "Try again" on the page a closed site shows. Nobody can sign in then (the accounts are part of what's being put back), so
 * it asks for no proof, and it can't do harm: it only starts the restore that's waiting anyway, from the backup it was
 * started with, one at a time and at most once a minute.
 */
final class TryAgainController
{
    public const PATH = '/forumwright/restore/again';

    public static function letThrough(): void
    {
        PreventRequestsDuringMaintenance::except(self::PATH);
    }

    public function __invoke(): RedirectResponse
    {
        if (Backups::canTryAgain()) {
            // After the answer, where the server can do that: the page then shows it's at work.
            app()->terminating(function (): void {
                if (function_exists('ignore_user_abort')) { // some hosts switch it off
                    ignore_user_abort(true);
                }
                TimeLimit::raise(0);
                try {
                    if ($open = Backups::unfinished()) {
                        app(Backups::class)->restore($open['backup']);
                    }
                } catch (Throwable) {
                    // The note has the reason, and the site stays closed.
                }
            });
        }

        return new RedirectResponse(url('/'), 303, ['Cache-Control' => 'no-store']);
    }
}
