<?php

namespace Forumwright\Console;

use Forumwright\Access\AccessResolver;
use Forumwright\Access\AuditLog;
use Forumwright\Models\Role;
use Forumwright\Models\User;
use Forumwright\Passkeys\Site;
use Illuminate\Console\Command;

/**
 * The first Owner of a new site: an account the person made themselves (their own password, their
 * confirmed email) is given the Owner role from the server's console. Logged like any role change.
 */
class MakeOwner extends Command
{
    protected $signature = 'forumwright:make-owner {email : The email address of an existing, confirmed account}';

    protected $description = 'Give an existing, confirmed account the Owner role';

    public function handle(AuditLog $audit, AccessResolver $access): int
    {
        $user = User::query()->where('email', (string) $this->argument('email'))->first();
        if ($user === null) {
            $this->error('No account has that email address. Sign up on the site first, then run this again.');

            return self::FAILURE;
        }
        if ($user->email_verified_at === null) {
            $this->error('That account has not confirmed its email address yet.');

            return self::FAILURE;
        }
        $owner = Role::query()->where('key', 'owner')->firstOrFail();
        if ($user->assignedRoles()->whereKey($owner->id)->exists()) {
            $this->info('@'.$user->handle.' is already an Owner.');

            return self::SUCCESS;
        }
        $user->assignedRoles()->attach($owner->id, ['created_at' => now()]);
        $audit->record(null, 'role.granted', 'user', $user->id, ['role' => 'owner', 'via' => 'console']);
        $access->flush();
        $this->info('@'.$user->handle.' is now an Owner. The admin asks them to set up '.Site::whatToSetUp().' at first sign-in.');

        return self::SUCCESS;
    }
}
