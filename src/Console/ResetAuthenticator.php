<?php

namespace Forumwright\Console;

use Forumwright\Access\AuditLog;
use Forumwright\Models\User;
use Illuminate\Console\Command;

/**
 * The way back in for someone who lost their authenticator app and their recovery codes: only from the server (or its
 * cron page). Their password still counts, and the admin asks them to set up a new app.
 */
class ResetAuthenticator extends Command
{
    protected $signature = 'forumwright:reset-authenticator {email : The email address of the account that lost its authenticator app}';

    protected $description = 'Let someone who lost their authenticator app and recovery codes sign in with their password again';

    public function handle(AuditLog $audit): int
    {
        $user = User::query()->where('email', strtolower(trim((string) $this->argument('email'))))->first();
        if ($user === null) {
            $this->error('No account has that email address.');

            return self::FAILURE;
        }
        if (blank($user->getRawOriginal('app_authentication_secret'))) {
            $this->info('@'.$user->handle.' has no authenticator app set up: their password is all they need.');

            return self::SUCCESS;
        }
        // Its stored form is enough: after a move without the old APP_KEY nobody can read the secret, and this is the way back in.
        $user->forceFill(['app_authentication_secret' => null, 'app_authentication_recovery_codes' => null])->save();
        $audit->record(null, 'user.authenticator_reset', 'user', $user->id, ['via' => 'console']);
        $this->info('Done. @'.$user->handle.' signs in with their password now. The admin asks them to set up an authenticator app again.');

        return self::SUCCESS;
    }
}
