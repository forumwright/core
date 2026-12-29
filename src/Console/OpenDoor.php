<?php

namespace Forumwright\Console;

use Forumwright\Access\AuditLog;
use Forumwright\Door\Door;
use Illuminate\Console\Command;

/** Opens or closes the community from the server: also the way back in when nobody can sign in. */
final class OpenDoor extends Command
{
    protected $signature = 'forumwright:door {state? : open, members (only for members) or waiting (until you open it)} {--delete-elsewhere : With members: also ask Mastodon and the others to delete what went there}';

    protected $description = 'Show or change whether the community is closed to visitors';

    public function handle(Door $door, AuditLog $audit): int
    {
        $state = $this->argument('state');
        if ($state === null) {
            $this->line(match ($door->state()) {
                Door::OPEN => 'Open: visitors see what your groups and tags allow.',
                Door::WAITING => 'Closed until you open it: only the owner and the people they named get in.',
                default => 'Only for members: everybody else meets the door.',
            });

            return self::SUCCESS;
        }
        if (! in_array($state, [Door::OPEN, Door::MEMBERS, Door::WAITING], true)) {
            $this->error('Write open, members or waiting.');

            return self::FAILURE;
        }
        $door->set($state, $this->option('delete-elsewhere') ? ['elsewhere' => Door::DELETE] : []);
        $audit->record(null, 'door.'.$state, 'site', 0, ['via' => 'console']);
        $this->info('Done.');

        return $this->call('forumwright:door');
    }
}
