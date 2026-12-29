<?php

namespace Forumwright\Admin\Concerns;

use Filament\Notifications\Notification;
use Forumwright\Access\AuditLog;
use Forumwright\Admin\Pages\BackupsAdmin;
use Forumwright\Backup\Backups;
use Forumwright\Backup\OldKeyGone;
use Forumwright\Backup\ReadingKeys;
use Forumwright\Federation\Keys;
use Forumwright\Models\User;
use Forumwright\Support\Pro;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\DB;
use Throwable;

/** The note about an APP_KEY that this site's data wasn't saved with (admin/old-key.blade.php), and its button. */
trait MakesNewKeys
{
    /** After a restore, or when the .env file was lost and made again: one look at the fediverse's keys tells, or whoever else keeps one. */
    protected static function oldKeyMissing(): bool
    {
        if (app(Backups::class)->keyMissing() || ! app(Keys::class)->readable()) {
            return true;
        }
        event($keys = new ReadingKeys);

        return ! $keys->read;
    }

    /** The old APP_KEY isn't coming back: what the site made itself and can't read any more is made anew, and the note goes. */
    public function oldKeyGone(Backups $backups, Keys $keys, AuditLog $audit): void
    {
        $me = auth()->user();
        abort_unless($me instanceof User && BackupsAdmin::isOwner($me), 403);
        if (! self::oldKeyMissing()) {
            Notification::make()->title('Everything can be read already.')->success()->send();

            return;
        }
        try {
            $reads = filled($me->getAppAuthenticationSecret()) || $me->getAppAuthenticationRecoveryCodes() !== null; // with only passkeys, the codes tell
        } catch (DecryptException) {
            $reads = false;
        }
        if (! $reads) { // a wrong key in .env right now is likelier than a lost one
            Notification::make()->title('Nothing was changed')->body('Your own authenticator app or recovery codes can’t be checked with this site’s APP_KEY either, so the key in the .env file may be the wrong one. Look at that first.')->danger()->persistent()->send();

            return;
        }
        try {
            DB::transaction(function () use ($keys, $audit, $me): void {
                $keys->forgetUnreadable();
                event(new OldKeyGone);
                $audit->record($me, 'backup.old_key_gone');
            });
        } catch (Throwable $e) {
            report($e);
            Notification::make()->title('Nothing was changed')->body('Something else went wrong. The log says what.')->danger()->persistent()->send();

            return;
        }
        Backups::settled();
        $pro = app(Pro::class)->active();
        Notification::make()->title('New keys are made when they’re needed')
            ->body('Still yours to do: enter the email password again, and the one for the mailbox replies come in to, in Email.'
                .($pro ? ' The same goes for the Stripe keys in Payments, the password in Search and the bots’ tokens in Networks.' : '')
                .' Other members with an authenticator app can’t sign in until you run php artisan forumwright:reset-authenticator with their email address.')
            ->success()->persistent()->send();
    }
}
