<?php

namespace Forumwright\Console;

use Forumwright\Backup\Backups;
use Forumwright\Update\Updater;
use Illuminate\Console\Command;
use Throwable;

/** Restore a backup: the database and its uploads as they were. Takes a backup of what's there first. */
final class Restore extends Command
{
    protected $signature = 'forumwright:restore {backup? : the backup file name (see forumwright:backup --list), or a path to one} {--force : don’t ask} {--unfinished : finish a restore that stopped halfway, from the same backup} {--ours-too : tables in this database that Forumwright didn’t make belong to it, too: the restore deletes them}';

    protected $description = 'Restore the community from a backup (a backup of the current data is taken first).';

    public function handle(Backups $backups): int
    {
        if ($this->option('unfinished')) {
            return $this->finish($backups);
        }
        $name = (string) $this->argument('backup');
        // A backup from elsewhere (a move to a new server): copy it in first.
        if (is_file($name) && ! str_starts_with((string) realpath($name), (string) realpath(Backups::dir()))) {
            $base = basename($name);
            if (! preg_match('/^forumwright-\d{8}-\d{6}-[a-z0-9-]+\.zip$/', $base)) {
                $this->error('That file isn’t named like a Forumwright backup (forumwright-<date>-<time>-<why>.zip).');

                return self::FAILURE;
            }
            copy($name, Backups::dir().'/'.$base);
            $name = $base;
        }
        $name = basename($name);
        if (! $this->option('force') && ! $this->confirm('Replace everything in this community with '.$name.'? A backup of what’s here now is taken first.')) {
            return self::FAILURE;
        }
        try {
            $r = $backups->restore($name, strangers: $this->option('ours-too') ? Backups::OURS : Backups::STOP);
        } catch (Throwable $e) {
            $this->error('Restore stopped: '.Backups::plainly($e).($backups->strangers() === [] || $this->option('ours-too') ? '' : ' On the command line, that tick is --ours-too.'));
            if (Backups::unfinished() !== null) {
                $this->line('The site stays closed, because only part of its data is back. Nothing in the backup is lost. If the disk is full, make some room, then run: php artisan forumwright:restore --unfinished');
            }

            return self::FAILURE;
        }
        $this->info("Restored {$r['rows']} rows in {$r['tables']} tables and {$r['files']} files.".($r['safety'] ? " What was here before is in {$r['safety']}." : ''));

        $this->aboutKey($r['key']);

        return self::SUCCESS;
    }

    private function aboutKey(?bool $fits): void
    {
        if ($fits === false) {
            $this->warn('One more step: this backup was made with another APP_KEY, so members’ authenticator codes and the site’s saved passwords and keys for email, search, payments and other networks can’t be read. Copy the APP_KEY line from the old site’s .env file into this one. Members’ own passwords still work.');
        }
    }

    /** Whether the scheduler should try again: five minutes between tries, and ten of them. */
    public static function due(): bool
    {
        $m = Backups::unfinished();

        return $m !== null ? $m['tries'] < 10 && time() - $m['tried_at'] > 300 && ! Backups::held() : Updater::abandoned();
    }

    private function finish(Backups $backups): int
    {
        try {
            if (Updater::databaseIsOut()) {
                $done = Updater::putDatabaseBack();
                $this->line($done ? 'The database from before the update is back. Open the update’s page again to put the previous version back and open the site.'
                    : 'The database couldn’t be put back yet: '.(Updater::state()['db_restore_failed'] ?? ''));

                return $done ? self::SUCCESS : self::FAILURE;
            }
            $open = Backups::unfinished();
            if ($open === null) {
                $this->info('No restore is waiting to be finished.');

                return self::SUCCESS;
            }
            $r = $backups->restore($open['backup'], strangers: $this->option('ours-too') ? Backups::OURS : Backups::STOP);
            $this->info("Finished: {$r['rows']} rows in {$r['tables']} tables and {$r['files']} files are back from {$open['backup']}.");
            $this->aboutKey($r['key']);

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error('Restore stopped again: '.Backups::plainly($e).' The site stays closed.');

            return self::FAILURE;
        }
    }
}
