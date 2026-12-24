<?php

namespace Forumwright\Console;

use Forumwright\Backup\Backups;
use Forumwright\Install\Installer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Number;
use RuntimeException;
use Throwable;

/**
 * Composer calls it right before it changes files, when every download is there and checked: the database is backed up, and then
 * visitors see "back in a moment" until AfterUpdate is done.
 */
final class BeforeUpdate extends Command
{
    protected $signature = 'forumwright:before-update';

    protected $description = 'Back up the database and close the site while Composer changes its files';

    protected $hidden = true;

    public function handle(Backups $backups): int
    {
        if (Installer::installing()) {
            file_put_contents(self::mark(), '');

            return self::SUCCESS;
        }
        // The same order as the one-click updater: the backup while the site is open, then it closes for the files. Cut off during
        // the backup, nothing has happened yet.
        if (! config('forumwright.backup_before_update')) {
            $this->warn('No backup first: FW_BACKUP_BEFORE_UPDATE is false in .env.');
        } elseif (! $this->backUp($backups)) {
            return self::FAILURE; // Composer stops here
        }
        if (! $this->laravel->isDownForMaintenance()) {
            // Written down before it closes: cut off right after, the next try still knows that it wasn't the owner.
            file_put_contents(self::closed(), '');
            $this->line('Closing the site for a moment. It opens again by itself.');
            $this->callSilently('down', ['--render' => 'errors.503', '--retry' => 15]);
        }
        file_put_contents(self::mark(), ''); // the artisan file stops here for the next packages

        return self::SUCCESS;
    }

    /** This update has its backup, and Composer is at work. */
    public static function mark(): string
    {
        return storage_path('framework/forumwright-updating');
    }

    /** An update closed the site, not its owner. */
    public static function closed(): string
    {
        return storage_path('framework/forumwright-closed');
    }

    private function backUp(Backups $backups): bool
    {
        $took = storage_path('framework/forumwright-backup-took');
        $last = (int) @file_get_contents($took);
        $this->line('Backing up the database first. The site stays open meanwhile.'.($last > 0 ? ' The last time it took '.$last.($last === 1 ? ' second.' : ' seconds.') : ''));
        try {
            $needs = array_sum(array_map(fn (array $t): int => (int) ($t['size'] ?? 0), Schema::getTables()));
            $free = function_exists('disk_free_space') ? @disk_free_space(Backups::dir()) : false;
            if ($free !== false && $free < $needs) {
                throw new RuntimeException('there are '.Number::fileSize($free).' of free space, and it may need '.Number::fileSize($needs).'. Make some room first.');
            }
            $began = microtime(true);
            $this->line('Backed up: '.$backups->create('before-update', false));
            file_put_contents($took, (string) max(1, (int) round(microtime(true) - $began)));

            return true;
        } catch (Throwable $e) {
            $this->error('Nothing was updated, because the backup before it failed: '.$e->getMessage());
            $this->line('Do you make your own? Then put FW_BACKUP_BEFORE_UPDATE=false in .env.');

            return false;
        }
    }
}
