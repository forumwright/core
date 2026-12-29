<?php

namespace Forumwright\Door;

use Forumwright\Backup\Backups;
use Forumwright\Pages\Renderer;
use Forumwright\Settings\Settings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The community closed: faces, banners and covers get a new address, and the old ones stop working. The web server hands
 * these out by itself, so whoever kept an address from the open days would go on seeing the picture.
 *
 * Some at a time, and it can be stopped anywhere: a file is copied, its row says the new name, then the old one goes. Every
 * move is noted before it's made, beside the backups, where a restore doesn't touch it. By that note the end finds old files
 * a crash left behind, and a backup without files finds the pictures that moved since.
 */
final class NewAddresses implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, Queueable;

    /** Where it is: which start this belongs to, which of PublicFiles, and the last row done. */
    public const KEY = 'site.door_files';

    /** Seconds of work in one go. */
    private const SECONDS = 20;

    private const CHUNK = 100;

    public int $tries = 1;

    public int $timeout = 120;

    public int $uniqueFor = 600;

    public static function start(): void
    {
        app(Settings::class)->set(self::KEY, ['run' => Str::random(12), 'at' => 0, 'id' => 0]);
        self::dispatch()->afterCommit();
    }

    /** Everything a restore brought back has an address from another day. Nothing to do on an open site where none ever moved. */
    public static function afterRestore(): void
    {
        app(Settings::class)->flush();
        if (app(Door::class)->closed() || is_file(self::log())) {
            self::start();
        }
    }

    public function handle(Settings $settings, PublicFiles $files, Door $door): void
    {
        $lock = Cache::lock('forumwright:door-files', $this->timeout + 30);
        if (! $lock->get()) {
            return; // the scheduler asks again while there's something left
        }
        self::$moves = null; // another worker may have moved some since
        $more = false;
        try {
            $until = microtime(true) + self::SECONDS;
            while (($now = self::now($settings)) !== null) {
                if (microtime(true) > $until) {
                    $more = config('queue.connections.'.config('queue.default').'.driver') !== 'sync'; // without a queue the scheduler goes on

                    return;
                }
                $kind = $files->all()[$now['at']] ?? null;
                if ($kind === null) {
                    if ($door->closed()) {
                        $this->sweep($files);
                    }
                    $this->note($settings, $now, null);

                    return;
                }
                $last = $this->some($kind, $now['id'], $door->closed());
                $this->note($settings, $now, $last === null ? ['at' => $now['at'] + 1, 'id' => 0] : ['id' => $last]);
            }
        } finally {
            $lock->release();
            if ($more) {
                self::dispatch();
            }
        }
    }

    /** @return array{run: string, at: int, id: int}|null read again each time: the owner may have opened or closed it meanwhile */
    private static function now(Settings $settings): ?array
    {
        $settings->flush();
        $now = $settings->get(self::KEY);

        return is_array($now) ? ['run' => (string) ($now['run'] ?? ''), 'at' => (int) ($now['at'] ?? 0), 'id' => (int) ($now['id'] ?? 0)] : null;
    }

    /**
     * @param  array{run: string, at: int, id: int}  $was
     * @param  array{at?: int, id: int}|null  $next
     */
    private function note(Settings $settings, array $was, ?array $next): void
    {
        if ((self::now($settings)['run'] ?? null) === $was['run']) { // another start begins from the top
            $next === null ? $settings->forget(self::KEY) : $settings->set(self::KEY, $next + $was);
        }
    }

    /**
     * @param  array{table: string, column: string, ends: \Closure(object): list<string>}  $kind
     * @return int|null the last row looked at; null: there are no more
     */
    private function some(array $kind, int $after, bool $closed): ?int
    {
        ['table' => $table, 'column' => $column, 'ends' => $ends] = $kind;
        $rows = DB::table($table)->where('id', '>', $after)->whereNotNull($column)->where($column, '<>', '')->orderBy('id')->limit(self::CHUNK)->get();
        $disk = Storage::disk('public');
        $moved = 0;
        foreach ($rows as $row) {
            $old = (string) $row->{$column};
            $all = $ends($row);
            $there = fn (string $name): bool => $all !== [] && $disk->exists($name.$all[0]);
            if (! $there($old)) { // a backup without files, from before it moved
                $new = self::movedTo($old, $there);
                $moved += $new === null ? 0 : DB::table($table)->where($column, $old)->update([$column => $new]);

                continue;
            }
            if (! $closed) {
                continue;
            }
            $new = self::another($old);
            self::write($old, $new, $all);
            foreach ($all as $end) {
                if ($disk->exists($old.$end) && ! $disk->copy($old.$end, $new.$end)) {
                    throw new \RuntimeException('A picture could not be copied: is the disk full?'); // the old one stays, and is tried again
                }
            }
            // Several rows may share one file. None: it was changed just now, and the new one has an address nobody knows.
            $rowsNow = DB::table($table)->where($column, $old)->update([$column => $new]);
            $disk->delete(array_map(fn (string $end): string => ($rowsNow === 0 ? $new : $old).$end, $all));
            $moved += $rowsNow;
        }
        if ($moved > 0) {
            app(Renderer::class)->forget(); // built pages have the addresses in them
        }

        return $rows->count() < self::CHUNK ? null : (int) $rows->last()?->id;
    }

    /** Stopped between a row and its old file: the old one is still there, and no row names it. */
    private function sweep(PublicFiles $files): void
    {
        $disk = Storage::disk('public');
        foreach (self::moves() as $old => ['ends' => $ends]) {
            $left = array_values(array_filter(array_map(fn (string $end): string => $old.$end, $ends), $disk->exists(...)));
            if ($left === [] || collect($files->all())->contains(fn (array $k): bool => DB::table($k['table'])->where($k['column'], $old)->exists())) {
                continue;
            }
            $disk->delete($left);
        }
    }

    /** The same place and the same kind of file, with another name nobody can guess. */
    private static function another(string $old): string
    {
        $name = basename($old);
        $ext = pathinfo($name, PATHINFO_EXTENSION);

        return dirname($old).'/'.(preg_match('/^g?\d+-/', $name, $m) === 1 ? $m[0] : '').Str::lower(Str::random(32)).($ext === '' ? '' : '.'.$ext);
    }

    /** @param \Closure(string): bool $there */
    private static function movedTo(string $old, \Closure $there): ?string
    {
        $moves = self::moves();
        for ($i = 0; $i < 50 && isset($moves[$old]); $i++) {
            $old = $moves[$old]['new'];
            if ($there($old)) {
                return $old;
            }
        }

        return null;
    }

    private static function log(): string
    {
        return Backups::dir().'/.moved-pictures';
    }

    /** @param list<string> $ends */
    public static function write(string $old, string $new, array $ends): void
    {
        if (@file_put_contents(self::log(), json_encode([$old, $new, $ends], JSON_UNESCAPED_SLASHES)."\n", FILE_APPEND | LOCK_EX) === false) {
            throw new \RuntimeException('There is no room to note which picture moves.');
        }
        if (self::$moves !== null) {
            self::$moves[$old] = ['new' => $new, 'ends' => $ends];
        }
    }

    /** @var array<string, array{new: string, ends: list<string>}>|null */
    private static ?array $moves = null;

    /** @return array<string, array{new: string, ends: list<string>}> old name => the last one it got */
    private static function moves(): array
    {
        if (self::$moves !== null) {
            return self::$moves;
        }
        $moves = [];
        foreach (is_file(self::log()) ? file(self::log(), FILE_IGNORE_NEW_LINES) ?: [] : [] as $line) {
            $m = json_decode($line, true);
            if (is_array($m) && count($m) === 3) { // not one that was cut off
                $moves[(string) $m[0]] = ['new' => (string) $m[1], 'ends' => array_map(strval(...), (array) $m[2])];
            }
        }

        return self::$moves = $moves;
    }
}
