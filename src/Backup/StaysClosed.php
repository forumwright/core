<?php

namespace Forumwright\Backup;

use Forumwright\Update\Updater;
use Illuminate\Foundation\FileBasedMaintenanceMode;

/**
 * Maintenance, plus one rule nobody can switch off by hand: while a restore or an update's database step isn't finished, the
 * site is closed. "php artisan up", a host's button or an older update page may take the maintenance file away; the note
 * the restore left is what counts. Costs a look at two small files per request, and never the database.
 */
final class StaysClosed extends FileBasedMaintenanceMode
{
    public function active(): bool
    {
        return parent::active() || Backups::unfinished() !== null || Updater::stoppedHalfway();
    }

    public function deactivate(): void
    {
        if (is_file($this->path())) {
            @unlink($this->path());
        }
    }

    /** @return array<string, mixed> */
    public function data(): array
    {
        $data = is_file($this->path()) ? json_decode((string) file_get_contents($this->path()), true) : null;

        return is_array($data) ? $data : ['except' => [], 'redirect' => null, 'retry' => 30, 'refresh' => null, 'secret' => null, 'status' => 503, 'template' => null];
    }
}
