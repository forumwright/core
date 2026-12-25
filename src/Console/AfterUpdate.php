<?php

namespace Forumwright\Console;

use Forumwright\Backup\Backups;
use Forumwright\Errors\Face;
use Forumwright\Install\Installer;
use Forumwright\Settings\Settings;
use Forumwright\Support\Release;
use Forumwright\Update\Updates;
use Illuminate\Console\Command;

/** What follows a Composer update, or a move into a new folder: public files, database, caches. Safe to run again. */
final class AfterUpdate extends Command
{
    protected $signature = 'forumwright:after-update';

    protected $description = 'Bring the public files and the database up to the installed version';

    public function handle(): int
    {
        if (Release::composer() !== null && ! Release::publish(now: true)) {
            $this->error((Release::trouble() ?? 'The public folder can’t be written to.').' Run this again as the user your website runs as.');

            return self::FAILURE;
        }
        $asked = BeforeUpdate::mark();
        if (Installer::installing()) {
            @unlink($asked);
            $this->info('Next: point your web server at the public folder and open the site to finish the install.');

            return self::SUCCESS;
        }
        $lock = fopen(storage_path('framework/forumwright-after-update.lock'), 'c');
        if ($lock === false || ! flock($lock, LOCK_EX)) { // the cron job and a person at once
            return self::FAILURE;
        }
        // On a site from the zip it's asked by hand: after the site moved into a new folder.
        if (Release::composer() === null || ! Release::settled()) {
            // The list of packages too: without Composer's scripts it's still the one from before.
            foreach (['config:clear', 'route:clear', 'view:clear', 'package:discover'] as $clear) {
                $this->callSilently($clear);
            }
            if ($this->call('migrate', ['--force' => true]) !== self::SUCCESS) {
                return self::FAILURE;
            }
            Release::settle();
            if (! file_exists(public_path('storage'))) {
                $this->callSilently('storage:link');
            }
            $this->callSilently('queue:restart'); // workers keep the old version in memory
            app(Backups::class)->prune(nightly: PHP_INT_MAX, updates: 2);
        }
        Face::keep(app(Settings::class));
        // Closed by the update, and only then: a site its owner closed stays closed.
        if (is_file(BeforeUpdate::closed())) {
            $this->callSilently('up');
            @unlink(BeforeUpdate::closed());
        }
        @unlink($asked);
        $this->info('Forumwright '.Updates::current().' is ready.');
        // Composer says "nothing to update" and leaves it at that. Only what the daily check found: nothing is asked for here.
        if (Release::composer() !== null && ($newer = Updates::available()) !== null) {
            $this->warn('Forumwright '.$newer['version'].' is out, and Composer stayed at '.Updates::current().'. Run “composer update forumwright/core -W”: it says what’s in the way.');
        }

        return self::SUCCESS;
    }
}
