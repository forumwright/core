<?php

namespace Forumwright\Support;

use Cron\CronExpression;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;

/**
 * Many hosts run a cron job every 5 or 15 minutes only, or at odd minutes, and Laravel runs a task only in its exact minute.
 * So each turn also starts what was due since its last start: once, however many turns it missed. Each task's last start is
 * the time of a small file, which a cleared cache leaves alone.
 */
final class MissedTasks
{
    /** After a pause: no more late tasks this turn once it has taken this long. The one waiting longest always gets its turn. */
    private const SECONDS = 10;

    public static function prepare(Schedule $schedule): void
    {
        if (app()->isDownForMaintenance()) {
            return; // they don't run now, and asking one whether it may needs the database, which may be the thing being put back
        }
        $now = Carbon::now();
        $dir = storage_path('framework/schedule');
        if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
            return; // can't remember anything: exact minutes only
        }
        $late = [];
        foreach ($schedule->events() as $event) {
            if (str_starts_with($event->expression, '* ')) {
                continue;
            }
            $file = $dir.'/'.basename($name = $event->mutexName());
            clearstatcache(true, $file);
            $last = @filemtime($file);
            if ($last === false || $last > $now->getTimestamp() + 60) {
                @touch($file, $now->getTimestamp()); // first seen: from here on

                continue;
            }
            $due = (new CronExpression($event->expression))
                ->getPreviousRunDate($now->copy()->setTimezone($event->timezone ?: config('app.timezone')), 0, true)->getTimestamp();
            if ($last >= $due) {
                $event->skip(true);

                continue;
            }
            $event->before(fn () => @touch($file, Carbon::now()->getTimestamp()));
            if ($due < $now->copy()->startOfMinute()->getTimestamp()) {
                $late[] = [$last, $event];
                if (! $event instanceof CallbackEvent) {
                    $event->createMutexNameUsing($name); // the lock's name has the time in it
                }
                $event->cron('* * * * *');
            }
        }
        usort($late, fn (array $a, array $b) => $a[0] <=> $b[0]);
        $first = true;
        foreach ($late as [, $event]) {
            if ($first && $event->filtersPass(app())) {
                $first = false;

                continue;
            }
            $event->when(fn () => $now->diffInSeconds(Carbon::now()) < self::SECONDS);
        }
    }

    /** The line for the host's cron jobs, with this site's folder. */
    public static function cronLine(): string
    {
        $folder = base_path();

        return '* * * * * cd '.(preg_match('#^[\w/.:@+-]+$#', $folder) ? $folder : escapeshellarg($folder)).' && php artisan schedule:run >/dev/null 2>&1';
    }
}
