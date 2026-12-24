<?php

namespace Forumwright\Console;

use Forumwright\Access\AuditLog;
use Forumwright\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Password;

/** "Forgot your password?" for a site that doesn't send email: the same link, shown on the server. */
class ResetLink extends Command
{
    protected $signature = 'forumwright:reset-link {email : The email address of the account that needs a new password}';

    protected $description = 'Show a link to choose a new password, for a site that doesn’t send email';

    public function handle(AuditLog $audit): int
    {
        $user = User::query()->where('email', strtolower(trim((string) $this->argument('email'))))->first();
        if ($user === null) {
            $this->error('No account has that email address.');

            return self::FAILURE;
        }
        $audit->record(null, 'password.reset_link', 'user', $user->id, ['via' => 'console']);
        $this->info('Open this link in the browser @'.$user->handle.' uses. It works once, for '.config('auth.passwords.users.expire').' minutes. Whoever has it can set the password, so don’t share it.');
        $this->line(route('password.reset', ['token' => Password::createToken($user), 'email' => $user->email]));

        return self::SUCCESS;
    }
}
