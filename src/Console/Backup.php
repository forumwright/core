<?php

namespace Forumwright\Console;

use Forumwright\Backup\Backups;
use Forumwright\Settings\Settings;
use Illuminate\Console\Command;

/** A backup of the whole community (database and uploads), from the command line or the nightly schedule. */
final class Backup extends Command
{
    protected $signature = 'forumwright:backup {--reason=manual : manual or nightly} {--no-files : the database only, not the uploads} {--list : list the backups instead}';

    protected $description = 'Back up the community: its database and, unless --no-files, the uploaded files.';

    public function handle(Backups $backups, Settings $settings): int
    {
        if ($this->option('list')) {
            $rows = array_map(fn ($b) => [$b['name'], number_format($b['size'] / 1048576, 1).' MB', ['broken' => 'This file can’t be opened', 'renamed' => 'Renamed: give it its first name back'][$b['reason']] ?? $b['reason'], $b['version'], $b['created_at']->toDateTimeString()], $backups->list());
            $this->table(['Backup', 'Size', 'Why', 'Version', 'Made (UTC)'], $rows);

            return self::SUCCESS;
        }
        $reason = in_array($this->option('reason'), ['manual', 'nightly'], true) ? (string) $this->option('reason') : 'manual';
        if ($reason === 'nightly' && ! (bool) $settings->get('backups.nightly', true)) {
            return self::SUCCESS;
        }
        $name = $backups->create($reason, ! $this->option('no-files') && ($reason !== 'nightly' || (bool) $settings->get('backups.nightly_files', true)));
        $this->info('Backed up: '.$name.' ('.number_format((int) filesize(Backups::dir().'/'.$name) / 1048576, 1).' MB)');
        if ($reason === 'nightly') {
            $backups->prune(max(1, (int) $settings->get('backups.keep_nightly', 7)));
        }

        return self::SUCCESS;
    }
}
