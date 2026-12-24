<?php

namespace Forumwright\Console;

use Forumwright\Update\Updates;
use Illuminate\Console\Command;

final class CheckForUpdates extends Command
{
    protected $signature = 'forumwright:check-updates';

    protected $description = 'Check forumwright.com for a newer signed release (daily; Admin → Updates shows it)';

    public function handle(): int
    {
        $latest = Updates::latest(fresh: true);
        $this->info($latest === null ? 'No release information (none published, or its signature didn’t check out).'
            : (version_compare($latest['version'], Updates::current(), '>') ? 'Forumwright '.$latest['version'].' is available (this copy: '.Updates::current().').' : 'Up to date ('.Updates::current().').'));

        return self::SUCCESS;
    }
}
