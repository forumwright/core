<?php

namespace Forumwright\Console;

use Forumwright\Access\AuditLog;
use Forumwright\Access\TwoFactor;
use Forumwright\Models\Passkey;
use Forumwright\Models\User;
use Forumwright\Passkeys\Site;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * The way back in for someone who lost their authenticator app and their recovery codes: only from the server (or its
 * cron page). Their password still counts, and the admin asks them to set up a new app.
 */
class ResetAuthenticator extends Command
{
    protected $signature = 'forumwright:reset-authenticator {email : The email address of the account that lost its authenticator app or passkeys}';

    protected $description = 'Let someone who lost their authenticator app or passkeys, and their recovery codes, sign in with their password again';

    public function handle(AuditLog $audit, TwoFactor $two): int
    {
        $user = User::query()->where('email', strtolower(trim((string) $this->argument('email'))))->first();
        if ($user === null) {
            $this->error('No account has that email address.');

            return self::FAILURE;
        }
        if (! $two->on($user)) {
            $this->info('@'.$user->handle.' has no authenticator app or passkey set up: their password is all they need.');

            return self::SUCCESS;
        }
        // Its stored form is enough: after a move without the old APP_KEY nobody can read the secret, and this is the way back in.
        DB::transaction(function () use ($user): void {
            $user->forceFill(['app_authentication_secret' => null, 'app_authentication_recovery_codes' => null])->save();
            Passkey::query()->where('user_id', $user->id)->delete();
        });
        $audit->record(null, 'user.authenticator_reset', 'user', $user->id, ['via' => 'console']);
        $this->info('Done. @'.$user->handle.' signs in with their password now. The admin asks them to set up '.Site::whatToSetUp().' again.');

        return self::SUCCESS;
    }
}
