<?php

namespace Forumwright\Backup;

use Forumwright\Door\Door;
use Forumwright\Door\NewAddresses;
use Forumwright\Errors\Face;
use Forumwright\Extensions\Extension;
use Forumwright\Extensions\ExtensionManager;
use Forumwright\Extensions\Job;
use Forumwright\Extensions\Sets;
use Forumwright\Mail\Faces;
use Forumwright\Settings\Settings;
use Forumwright\Support\SafeFile;
use Forumwright\Update\Updates;
use Generator;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Backups of the whole community, written in PHP so they work on shared hosting (no mysqldump or pg_dump there).
 *
 * A backup is one zip: manifest.json (version, database, row counts, a checksum of the data), database.jsonl (every
 * Forumwright table's rows as JSON lines, read in chunks so a big forum never sits in memory) and, when asked, the
 * uploaded files. The rows are database-neutral: a MariaDB backup restores onto PostgreSQL and the other way round.
 *
 * Restore rebuilds the schema with this copy's own migrations (so a backup restores onto the same Forumwright
 * version: the updater's Undo puts the old code back first), then loads the rows in foreign-key order and moves
 * PostgreSQL's id counters past them. It always takes a backup of what's there first.
 */
final class Backups
{
    public const FORMAT = 1;

    /** Folders under storage/app that are never backed up: work in progress, and backups themselves. */
    private const SKIP_DIRS = ['private/livewire-tmp', 'private/updates', 'private/backups', 'private/extension-migrations', 'private/extensions', 'private/'.Faces::FOLDER];

    private const CHUNK = 1000;

    private const MARK = '.restoring.json';

    private const LAST = '.restored.json';

    /** Tables that are rebuilt by themselves and never worth restoring: the cache and its locks. */
    private const SKIP_TABLES = ['migrations', 'cache', 'cache_locks'];

    /** Our own backups' names: nothing else is ever opened, sent or deleted. */
    private const NAME = '/^forumwright-\d{8}-\d{6}-[a-z0-9-]+\.zip$/D';

    /** What a running site writes by itself, and what must not happen twice (a job that sent its email already). */
    private const LEAVE_TABLES = ['sessions', 'jobs', 'job_batches', 'failed_jobs'];

    /**
     * What a restore does with the tables strangers() names. STOP: somebody chose this restore, on the page or the command
     * line: it stops before anything is touched and names them. LEAVE: the way back of an update or of an extension, minutes
     * after its own backup: the ones that backup knows are not touched, and nobody is asked. OURS: the owner's word that
     * they're Forumwright's: dropped and loaded like the rest.
     */
    public const STOP = 'stop';

    public const LEAVE = 'leave';

    public const OURS = 'ours';

    /** @var list<string> the tables this restore leaves alone (LEAVE) */
    private array $leave = [];

    /** For the tests: how many bytes the disk has room for. Null asks the disk. */
    public static ?int $room = null;

    public function __construct(private readonly Connection $db) {}

    public static function dir(): string
    {
        $dir = (string) config('forumwright.backups_path', storage_path('app/private/backups'));
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
            // Belt and braces: storage is outside the web root, but a host that serves it still won't serve these.
            @file_put_contents($dir.'/.htaccess', "Require all denied\n");
        }

        return $dir;
    }

    /**
     * Write a backup. Returns its file name.
     *
     * @param  string  $reason  manual | nightly | before-update | before-restore
     */
    public function create(string $reason = 'manual', bool $withFiles = true): string
    {
        $stamp = now()->utc()->format('Ymd-His');
        $name = 'forumwright-'.$stamp.'-'.Str::slug($reason).'-'.Str::lower(Str::random(16)).'.zip'; // nobody can guess a backup's name
        $path = self::dir().'/'.$name;
        $work = self::dir().'/.tmp-'.$stamp.'-'.Str::random(6);
        @mkdir($work, 0700, true);
        try {
            $this->keepExtensionMigrations();
            $data = $work.'/database.jsonl';
            $counts = $this->dumpTables($data);
            $files = $withFiles ? $this->fileList() : [];
            $manifest = [
                'format' => self::FORMAT, 'app' => 'forumwright', 'version' => Updates::current(), 'reason' => $reason,
                'created_at' => now()->utc()->toIso8601String(), 'driver' => $this->db->getDriverName(),
                'tables' => $counts, 'migrations' => $this->db->table('migrations')->orderBy('id')->pluck('migration')->all(),
                'files' => count($files), 'sha256' => hash_file('sha256', $data),
            ];
            $zip = new ZipArchive;
            if ($zip->open($path.'.part', ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('The backup file couldn’t be created in '.self::dir().'.');
            }
            $zip->addFromString('manifest.json', (string) json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            $zip->addFile($data, 'database.jsonl');
            foreach ($files as $rel) {
                $zip->addFile(storage_path('app/'.$rel), 'files/'.$rel);
            }
            // Which extensions were installed: the list and the exact versions, never their code or anyone's keys.
            foreach (($set = Sets::current()) === null ? [] : ['composer.json', 'composer.lock'] as $list) {
                $zip->addFile(Sets::path($set).'/'.$list, 'extensions/'.$list);
            }
            if (! $zip->close()) {
                throw new RuntimeException('The backup file couldn’t be written (is the disk full?).');
            }
            rename($path.'.part', $path);
        } finally {
            $this->removeTree($work);
            @unlink($path.'.part');
        }

        return $name;
    }

    /**
     * The restore that started and isn't finished, or null. While there is one the site stays closed: its tables may be
     * half full. Kept in a file, because the database is what's being replaced.
     *
     * @return array{backup: string, door?: ?string, safety: ?string, reopen: bool, catch_up?: bool, strangers?: string, tries: int, tried_at: int, error: ?string}|null
     */
    public static function unfinished(): ?array
    {
        $m = is_file($file = self::dir().'/'.self::MARK) ? json_decode((string) file_get_contents($file), true) : null;

        return is_array($m) ? $m : null;
    }

    /**
     * Restore a backup: the database (and the files, when it has them) as they were. The site is closed while it runs and
     * opens again when everything is in; if it stops halfway it stays closed until a restore has finished.
     *
     * @param  bool  $catchUp  bring an older backup up to this version's database. Not when an update is being undone: the
     *                         older code comes back with it, and the change it stops at may be the one that failed.
     * @param  self::STOP|self::LEAVE|self::OURS  $strangers  what becomes of tables that aren't Forumwright's, in a database without a prefix
     * @return array{tables: int, rows: int, files: int, safety: ?string, key: ?bool}
     */
    public function restore(string $name, bool $safetyBackup = true, bool $catchUp = true, string $strangers = self::STOP): array
    {
        $lock = @fopen(self::dir().'/.restore.lock', 'c');
        $others = 0; // 1: someone else has it. Some network disks have no locks at all: go on without one there.
        if ($lock === false || (! @flock($lock, LOCK_EX | LOCK_NB, $others) && $others === 1)) {
            throw new RuntimeException('A restore is at work already.');
        }
        try {
            return $this->restoreAlone($name, $safetyBackup, $catchUp, $strangers);
        } finally {
            fclose($lock); // and when PHP is killed, the system lets go of it
        }
    }

    /**
     * The last restore that brought everything back. Whoever started one and was cut off asks this before starting over: the
     * scheduler or the button may have finished it since, and people may have posted.
     *
     * @return array{backup: string, finished_at: int, rows?: int, files?: int, safety?: ?string, key?: ?bool, app_key?: string}|null
     */
    public static function finished(): ?array
    {
        $m = is_file($file = self::dir().'/'.self::LAST) ? json_decode((string) file_get_contents($file), true) : null;

        return is_array($m) ? $m : null;
    }

    /** Whether a restore waits to be tried again: none at work now, and the last try a minute ago or more. */
    public static function canTryAgain(): bool
    {
        $m = self::unfinished();

        return $m !== null && time() - $m['tried_at'] >= 60 && ! self::held();
    }

    /** When a backup was made, from its name: said on a page anyone can open, where the name itself isn't. */
    public static function madeAt(string $name): ?Carbon
    {
        return preg_match('/^forumwright-(\d{8}-\d{6})-/', $name, $m) ? Carbon::createFromFormat('Ymd-His', $m[1], 'UTC') : null;
    }

    /**
     * Whether some request or command holds this lock now. Yes where the disk has no locks and nobody can tell: the scheduler
     * then leaves it alone, and the update's own page or a restore by hand goes on.
     */
    public static function held(?string $file = null): bool
    {
        $lock = @fopen($file ?? self::dir().'/.restore.lock', 'c');
        if ($lock === false) {
            return false;
        }
        $held = ! @flock($lock, LOCK_EX | LOCK_NB);
        fclose($lock);

        return $held;
    }

    /**
     * Whether this site's APP_KEY reads what's in its database: a backup from another server was written with that one's key,
     * and without it no authenticator code can be checked. Null when there's nothing to tell by, whatever the reason: it's a
     * hint, and never stops anything.
     */
    public function keyFits(): ?bool
    {
        try {
            $secret = $this->db->table('users')->whereNotNull('app_authentication_secret')->value('app_authentication_secret');
            if ($secret === null) {
                return null;
            }
            Crypt::decryptString((string) $secret);

            return true;
        } catch (DecryptException) {
            return false;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Whether the last restore left things this site's APP_KEY can't read. Whoever asks is in the admin, so they set up a
     * new authenticator app since: the old key in place of this one would lock them out. It goes beside it
     * (APP_PREVIOUS_KEYS), and once everything reads, this is over for good.
     */
    public function keyMissing(): bool
    {
        $last = self::finished();
        if (($last['key'] ?? null) !== false) {
            return false;
        }
        if (hash_equals($last['app_key'] ?? '', self::keyPrint()) || $this->unreadable()) {
            return true;
        }
        self::settled();

        return false;
    }

    /** Whether anything we can tell by was saved with a key this site doesn't have: codes of authenticator apps, fediverse keys. */
    private function unreadable(): bool
    {
        foreach ([['users', 'app_authentication_secret'], ['users', 'app_authentication_recovery_codes'], ['fed_keys', 'private_key']] as [$table, $column]) {
            foreach ($this->db->table($table)->where($column, '!=', '')->select(['id', $column])->lazyById(500) as $row) {
                try {
                    Crypt::decryptString((string) $row->{$column});
                } catch (DecryptException) {
                    return true;
                }
            }
        }

        return false;
    }

    /** The owner has done what the note said. */
    public static function settled(): void
    {
        if (($last = self::finished()) !== null) {
            SafeFile::put(self::dir().'/'.self::LAST, (string) json_encode(['key' => null] + $last, JSON_UNESCAPED_SLASHES));
        }
    }

    /** Tells one APP_KEY (and any APP_PREVIOUS_KEYS beside it) from another, and says nothing about either. */
    private static function keyPrint(): string
    {
        return hash_hmac('sha256', 'forumwright-restore', implode('|', Crypt::getAllKeys()));
    }

    /** @return array{tables: int, rows: int, files: int, safety: ?string, key: ?bool} */
    private function restoreAlone(string $name, bool $safetyBackup, bool $catchUp, string $strangers): array
    {
        $path = $this->path($name);
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('That backup can’t be opened.');
        }
        $manifest = json_decode((string) $zip->getFromName('manifest.json'), true);
        if (! is_array($manifest) || ($manifest['app'] ?? '') !== 'forumwright' || (int) ($manifest['format'] ?? 0) > self::FORMAT) {
            throw new RuntimeException('That isn’t a Forumwright backup this version can read.');
        }
        $files = $this->migrationFiles();
        $missing = array_diff((array) $manifest['migrations'], array_keys($files));
        if ($missing !== []) {
            throw new RuntimeException('That backup has tables this copy can’t build ('.implode(', ', array_slice($missing, 0, 3)).(count($missing) > 3 ? ' and '.(count($missing) - 3).' more' : '')
                .'): it was made by a newer Forumwright ('.($manifest['version'] ?? '?').'), or with an extension that isn’t here. Update this copy or add the extension, then restore it.');
        }
        // Before anything is touched: a restore drops every table it takes for its own, and never one that may be somebody else's.
        // One that was cut off goes on as it began; the owner's word counts whenever it's given.
        $strangers = $strangers === self::OURS ? self::OURS : (self::unfinished()['strangers'] ?? $strangers);
        $theirs = $strangers === self::OURS ? [] : $this->strangers();
        if ($strangers === self::STOP && $theirs !== []) {
            throw new RuntimeException(trans_choice('forumwright::admin.restore_strangers', count($theirs), ['tables' => self::named($theirs)]));
        }
        // On the way back, a neighbor's tables are the ones the backup of a few minutes ago knows. One that came since was made by
        // the update or the extension itself, whose migration may be gone with its files: that one goes with the rest.
        $this->leave = array_values(array_intersect($theirs, array_keys((array) ($manifest['tables'] ?? []))));
        app(ExtensionManager::class)->autoloadAll(); // an extension's migrations may use its own classes, and it may be off
        $work = self::dir().'/.restore-'.Str::random(8);
        @mkdir($work, 0700, true);
        $closed = false;
        try {
            if (! $this->unpack($zip, $work) || hash_file('sha256', $work.'/database.jsonl') !== ($manifest['sha256'] ?? '')) {
                throw new RuntimeException('That backup is damaged, or there’s no room to unpack it: its data doesn’t match its checksum.');
            }
            if (! app()->isDownForMaintenance()) {
                $closed = true;
                Artisan::call('down', ['--retry' => 30]);
            }
            // After one that stopped halfway there's nothing here worth saving: the first try's safety backup is the one.
            $before = self::unfinished();
            if ($before !== null && $before['backup'] === $name) {
                $catchUp = $before['catch_up'] ?? $catchUp; // the same one, going on; another backup is a choice of its own
            }
            $safety = $before !== null ? $before['safety'] : ($safetyBackup ? $this->create('before-restore') : null);
            $door = $before !== null ? $before['door'] ?? null : $this->door(); // after one that stopped halfway, only the note knows
            $mark = ['backup' => $name, 'door' => $door, 'safety' => $safety, 'reopen' => $before['reopen'] ?? $closed, 'catch_up' => $catchUp, 'strangers' => $strangers, 'tries' => ($before['tries'] ?? 0) + 1, 'tried_at' => time(), 'error' => null];
            self::mark($mark); // before the first table goes; when it can't be written, none does
            // The schema of the backup's own version: every migration it had, and none it didn't. Only this site's own
            // tables go (never migrate:fresh, which drops a shared database's other sites too).
            // Exactly the backup's migrations, in its order, one file at a time: never one it didn't have (during a failed
            // update, that would be the very migration that just failed).
            $this->dropOwnTables();
            foreach ((array) $manifest['migrations'] as $m) {
                Artisan::call('migrate', ['--force' => true, '--path' => $files[$m], '--realpath' => true]);
            }
            $rows = $this->loadTables($work.'/database.jsonl');
            $this->stayClosed($door);
            $files = $this->restoreFiles($zip);
            $this->keepExtensionList($zip);
            if ($catchUp) { // a backup from before an update: this version's own changes to the database follow, before anyone comes in
                Artisan::call('migrate', ['--force' => true]);
            }
            Artisan::call('cache:clear');
            @touch(ExtensionManager::changed()); // which extensions are on came with the rows, so a cached list of addresses is an old one
            Face::keep(new Settings($this->db)); // the rows came in past Settings::set(): the name and color are the backup's now
            rescue(fn () => NewAddresses::afterRestore()); // everything is back by now, and a picture is no reason to stay closed
            $key = $this->keyFits();
        } catch (Throwable $e) {
            if (isset($mark)) {
                try {
                    self::mark(['error' => self::plainly($e)] + $mark);
                } catch (Throwable) {
                    // No room for the reason: the mark itself is there.
                }
            } elseif ($closed && self::unfinished() === null) {
                Artisan::call('up'); // nothing was touched
            }
            throw $e;
        } finally {
            $this->leave = [];
            $zip->close();
            $this->removeTree($work);
        }
        try {
            SafeFile::put(self::dir().'/'.self::LAST, (string) json_encode(['backup' => $name, 'finished_at' => time(), 'rows' => $rows, 'files' => $files, 'safety' => $safety, 'key' => $key, 'app_key' => self::keyPrint()], JSON_UNESCAPED_SLASHES));
        } catch (Throwable) {
            // Everything is back; only who asks later whether it is can't be told.
        }
        @unlink(self::dir().'/'.self::MARK);
        if ($mark['reopen']) {
            Artisan::call('up');
        }

        return ['tables' => count((array) $manifest['tables']), 'rows' => $rows, 'files' => $files, 'safety' => $safety, 'key' => $key];
    }

    /**
     * The backup's rows, out of the zip. A zip of a few kilobytes can say it holds more than the disk has room for: the size it
     * says is compared with the room first, and never more than that is written.
     */
    private function unpack(ZipArchive $zip, string $work): bool
    {
        $says = $zip->statName('database.jsonl')['size'] ?? null;
        if ($says === null) {
            return false;
        }
        $room = self::$room ?? @disk_free_space($work);
        if ($room !== false && $says > $room) {
            throw new RuntimeException(__('forumwright::admin.restore_no_room', ['needs' => number_format($says / 1048576, 1), 'free' => number_format($room / 1048576, 1)]));
        }
        $in = $zip->getStream('database.jsonl');
        $out = fopen($work.'/database.jsonl', 'wb');
        try {
            return $in !== false && $out !== false && stream_copy_to_stream($in, $out, $says + 1) === $says;
        } finally {
            $in === false || fclose($in);
            $out === false || fclose($out);
        }
    }

    /** What the settings say about a closed community, as it's written there. Null while it's open. */
    private function door(): ?string
    {
        $door = $this->db->getSchemaBuilder()->hasTable('settings') ? $this->db->table('settings')->where('key', Door::KEY)->value('value') : null;

        return $door === null || (json_decode((string) $door, true)['state'] ?? null) === Door::OPEN ? null : (string) $door;
    }

    /** A backup from the open days doesn't open a community that's closed now. */
    private function stayClosed(?string $door): void
    {
        if ($door !== null) {
            $this->db->table('settings')->upsert([['key' => Door::KEY, 'value' => $door]], ['key'], ['value']);
        }
    }

    /** @param array<string, mixed> $mark */
    private static function mark(array $mark): void
    {
        SafeFile::put(self::dir().'/'.self::MARK, (string) json_encode($mark, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    /** What went wrong, without the rows a failed query carries along: this is shown on a page. */
    public static function plainly(Throwable $e): string
    {
        return mb_substr(($e instanceof QueryException ? $e->getPrevious()?->getMessage() : null) ?? $e->getMessage(), 0, 300);
    }

    /**
     * Everything in the folder. What can't be opened, like an upload that was cut off, is there too, as 'broken', and what
     * path() wouldn't take, like a second download's "… (1).zip", as 'renamed'. Neither is ever tidied away by itself.
     *
     * @return list<array{name: string, size: int, created_at: Carbon, reason: string, version: string, files: int}>
     */
    public function list(): array
    {
        $out = [];
        foreach (glob(self::dir().'/forumwright-*.zip') ?: [] as $file) {
            $zip = new ZipArchive;
            $m = null;
            if (filesize($file) > 0 && $zip->open($file) === true) {
                $m = json_decode((string) $zip->getFromName('manifest.json'), true);
                $zip->close(); // only what was opened: PHP throws otherwise
            }
            try { // what it says about itself has to be the kind of thing it is: a date that's none, or a list where a word belongs, is a file that can't be read
                $m = is_array($m) && ($m['app'] ?? '') === 'forumwright' ? $m : ['reason' => 'broken'];
                $one = ['name' => basename($file), 'size' => (int) filesize($file), 'created_at' => Carbon::parse((string) ($m['created_at'] ?? '@'.filemtime($file))),
                    'reason' => (string) ($m['reason'] ?? 'manual'), 'version' => (string) ($m['version'] ?? '?'), 'files' => (int) ($m['files'] ?? 0)];
            } catch (Throwable) {
                $one = ['name' => basename($file), 'size' => (int) filesize($file), 'created_at' => Carbon::createFromTimestamp((int) filemtime($file)), 'reason' => 'broken', 'version' => '?', 'files' => 0];
            }
            if (! preg_match(self::NAME, basename($file))) {
                $one['reason'] = 'renamed';
            }
            $out[] = $one;
        }
        usort($out, fn ($a, $b) => $b['created_at'] <=> $a['created_at']);

        return $out;
    }

    /** Keep the newest $nightly nightly backups and $updates before-update ones; manual backups stay until deleted. */
    public function prune(int $nightly = 7, int $updates = 2): int
    {
        $gone = 0;
        foreach (['nightly' => $nightly, 'before-update' => $updates, 'before-restore' => 2, 'before-extension' => 3] as $reason => $keep) {
            foreach (array_slice(array_values(array_filter($this->list(), fn ($b) => $b['reason'] === $reason)), $keep) as $old) {
                $gone += $this->delete($old['name']) ? 1 : 0;
            }
        }

        return $gone;
    }

    /** What a renamed one was called, when that's easy to tell: browsers add " (1)" to a second download. */
    public static function firstName(string $name): ?string
    {
        $was = (string) preg_replace('/\s*\(\d+\)\.zip$/', '.zip', $name);

        return preg_match(self::NAME, $was) ? $was : null;
    }

    public function delete(string $name): bool
    {
        $open = self::unfinished();
        if ($open !== null && in_array($name, [$open['backup'], $open['safety']], true)) {
            return false; // the site is being put back from it
        }

        return @unlink($this->path($name));
    }

    /** The backup's full path; only names of our own backups, never a path from outside. */
    public function path(string $name): string
    {
        if (! preg_match(self::NAME, $name) || ! is_file(self::dir().'/'.$name)) {
            throw new RuntimeException('No such backup.');
        }

        return self::dir().'/'.$name;
    }

    /** @return array<string, int> table => rows, the tables in the order a restore loads them */
    private function dumpTables(string $file): array
    {
        $out = fopen($file, 'wb');
        if ($out === false) {
            throw new RuntimeException('The backup couldn’t be written in '.self::dir().'.');
        }
        $write = static function (string $line) use ($out): void {
            if (@fwrite($out, $line) !== strlen($line)) {
                throw new RuntimeException('The backup couldn’t be written (is the disk full?).'); // never a backup with rows missing
            }
        };
        $counts = [];
        try {
            foreach ($this->tables() as $table) {
                if (in_array($table, self::SKIP_TABLES, true)) {
                    continue; // the migrations are rebuilt by the restore itself; the cache rebuilds itself
                }
                $columns = array_column($this->db->getSchemaBuilder()->getColumns($table), 'name');
                $write(json_encode(['table' => $table, 'columns' => $columns])."\n");
                $n = 0;
                foreach ($this->lines($table, $columns) as $line) {
                    $write($line."\n");
                    $n++;
                }
                $counts[$table] = $n;
            }
        } finally {
            fclose($out);
        }

        return $counts;
    }

    /**
     * A table's rows as they are in a backup, read in chunks. In an order without ties: with one, a page could repeat a row and
     * miss another.
     *
     * @param  list<string>  $columns
     * @return iterable<string>
     */
    private function lines(string $table, array $columns): iterable
    {
        if (in_array($table, (array) config('forumwright.backups_empty'), true)) {
            return;
        }
        $query = $this->db->table($table);
        if (in_array('id', $columns, true)) {
            $rows = $query->lazyById(self::CHUNK);
        } else {
            $unique = array_filter($this->db->getSchemaBuilder()->getIndexes($table), fn ($i) => $i['unique']);
            usort($unique, fn ($a, $b) => $b['primary'] <=> $a['primary']);
            foreach ($unique[0]['columns'] ?? [$columns[0]] as $column) {
                $query->orderBy($column);
            }
            $rows = $query->lazy(self::CHUNK);
        }
        foreach ($rows as $row) {
            yield json_encode(array_map([self::class, 'encode'], array_values((array) $row)), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        }
    }

    /** @param list<string>|null $only */
    private function loadTables(string $file, ?array $only = null): int
    {
        $in = fopen($file, 'rb');
        if ($in === false) {
            throw new RuntimeException('The backup’s data can’t be read.');
        }
        $total = 0;
        $table = null;
        $columns = [];
        $batch = [];
        // What the migrations seeded (roles, the default label…) goes: the backup's own rows replace it.
        foreach (array_reverse($this->own()) as $t) {
            if ($t !== 'migrations' && ($only === null || in_array($t, $only, true))) {
                $this->db->table($t)->delete();
            }
        }
        try {
            while (($line = fgets($in)) !== false) {
                $row = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
                if (isset($row['table'])) {
                    $total += $this->insert($table, $batch);
                    $batch = [];
                    $table = (string) $row['table'];
                    if (($only !== null && ! in_array($table, $only, true)) || in_array($table, $this->leave, true)) {
                        $table = null;

                        continue;
                    }
                    $columns = (array) $row['columns'];
                    // A column the backup has that this schema doesn't is left out (the rows still load).
                    $have = array_column($this->db->getSchemaBuilder()->getColumns($table), 'name');
                    if ($have === []) { // no migration built it: another program's table that stood in a database without a prefix
                        $table = null;

                        continue;
                    }
                    $columns = array_map(fn ($c) => in_array($c, $have, true) ? $c : null, $columns);

                    continue;
                }
                if ($table === null) {
                    continue;
                }
                $record = [];
                foreach ($row as $i => $value) {
                    if (($columns[$i] ?? null) !== null) {
                        $record[$columns[$i]] = self::decode($value);
                    }
                }
                $batch[] = $record;
                if (count($batch) >= 200) {
                    $total += $this->insert($table, $batch);
                    $batch = [];
                }
            }
            $total += $this->insert($table, $batch);
        } finally {
            fclose($in);
        }
        $this->resetSequences();

        return $total;
    }

    /**
     * Put back the rows of every table that isn't as it was in a backup. The tables themselves have to be as they were
     * already. Cut off half-way, it can simply be called again.
     */
    public function restoreChanged(string $name): void
    {
        $zip = new ZipArchive;
        $work = self::dir().'/.rows-'.Str::random(8);
        @mkdir($work, 0700, true);
        try {
            if ($zip->open($this->path($name)) !== true || ! $this->unpack($zip, $work)
                || hash_file('sha256', $work.'/database.jsonl') !== (json_decode((string) $zip->getFromName('manifest.json'), true)['sha256'] ?? '')) {
                throw new RuntimeException('That backup is damaged, or there’s no room to unpack it.');
            }
            $door = $this->door();
            $sums = $this->sums($work.'/database.jsonl');
            $leave = [...self::LEAVE_TABLES, ...$this->strangers()]; // another program's rows are its own, whatever they were then
            $changed = array_values(array_filter(array_keys($sums), fn (string $table) => ! in_array($table, $leave, true) && $this->sum($table) !== $sums[$table]));
            if ($changed === [] || $this->repair($work.'/database.jsonl', $changed, $sums)) {
                return;
            }
            // Emptying a table can empty or change the ones that point at it: they come along.
            $parents = $this->parents();
            do {
                $before = count($changed);
                foreach ($parents as $table => $on) {
                    if (! in_array($table, $changed, true) && array_intersect($on, $changed) !== []) {
                        $changed[] = $table;
                    }
                }
            } while (count($changed) > $before);
            $this->loadTables($work.'/database.jsonl', $changed);
        } finally {
            $this->stayClosed($door ?? null);
            @$zip->close();
            $this->removeTree($work);
        }
    }

    /** @return array{int, int} */
    private function sum(string $table): array
    {
        $now = [0, 0];
        foreach ($this->lines($table, $this->columnsOf($table)) as $line) {
            $now = self::add($now, $line);
        }

        return $now;
    }

    /** @return list<string> */
    private function columnsOf(string $table): array
    {
        return array_column($this->db->getSchemaBuilder()->getColumns($table), 'name');
    }

    /**
     * Only the rows that differ: filling a big table again takes minutes, with the site closed. False when that didn't bring
     * back exactly what was there, or can't be done like this: then the tables are filled again as a whole.
     *
     * @param  list<string>  $changed
     * @param  array<string, array{int, int}>  $sums
     */
    private function repair(string $file, array $changed, array $sums): bool
    {
        $parents = $this->parents();
        // Without an id (settings, who has which tag): filled again by themselves, which nothing notices when nothing points at them.
        $whole = array_values(array_filter($changed, fn (string $table) => ! in_array('id', $this->columnsOf($table), true)));
        if (array_intersect($whole, array_merge(...array_values($parents))) !== []) {
            return false;
        }
        $tables = array_values(array_diff(array_intersect(array_keys($sums), $changed), $whole)); // parents first, as they are in a backup
        try {
            $extra = [];
            foreach ($tables as $table) {
                $extra[$table] = $this->repairRows($file, $table);
            }
            foreach (array_reverse($tables) as $table) { // last, when nothing that stays points at them anymore
                foreach (array_chunk($extra[$table], 500) as $ids) {
                    $this->db->table($table)->whereIn('id', $ids)->delete();
                }
            }
            if ($whole !== []) {
                $this->loadTables($file, $whole);
            }
        } catch (QueryException|TooMuch) {
            return false; // a unique value that moved between rows, say
        }
        foreach (array_unique([...$changed, ...array_keys(array_filter($parents, fn (array $on) => array_intersect($on, $tables) !== []))]) as $table) {
            if (isset($sums[$table]) && ! in_array($table, self::LEAVE_TABLES, true) && $this->sum($table) !== $sums[$table]) {
                return false;
            }
        }

        return true;
    }

    /**
     * Both are in the order of their ids, so one walk along them finds every difference.
     *
     * @return list<int|string> the ids of rows that weren't in the backup
     */
    private function repairRows(string $file, string $table): array
    {
        $columns = $this->columnsOf($table);
        $at = (int) array_search('id', $columns, true);
        $was = $this->backupLines($file, $table, $columns);
        $now = (function () use ($table, $columns) {
            yield from $this->lines($table, $columns);
        })();
        $extra = [];
        $fixed = 0;
        while ($was->valid() || $now->valid()) {
            if ($was->valid() && $now->valid() && $was->current() === $now->current()) {
                $was->next();
                $now->next();

                continue;
            }
            $old = $was->valid() ? (array) json_decode($was->current(), true, 512, JSON_THROW_ON_ERROR) : null;
            $new = $now->valid() ? (array) json_decode($now->current(), true, 512, JSON_THROW_ON_ERROR) : null;
            if (++$fixed > 20_000) {
                throw new TooMuch;
            }
            if ($old === null || ($new !== null && $new[$at] < $old[$at])) {
                $extra[] = $new[$at] ?? 0;
                $now->next();

                continue;
            }
            $row = array_combine($columns, array_map([self::class, 'decode'], $old));
            if ($new !== null && $new[$at] === $old[$at]) {
                $this->db->table($table)->where('id', $old[$at])->update($row);
                $now->next();
            } else {
                $this->db->table($table)->insert($row);
            }
            $was->next();
        }

        return $extra;
    }

    /**
     * @param  list<string>  $columns
     * @return Generator<int, string>
     */
    private function backupLines(string $file, string $table, array $columns): Generator
    {
        $in = fopen($file, 'rb') ?: throw new RuntimeException('The backup’s data can’t be read.');
        try {
            $mine = false;
            while (($line = fgets($in)) !== false) {
                if (str_starts_with($line, '{')) {
                    if ($mine) {
                        return;
                    }
                    $head = (array) json_decode($line, true, 512, JSON_THROW_ON_ERROR);
                    $mine = $head['table'] === $table;
                    if ($mine && $head['columns'] !== $columns) {
                        throw new TooMuch; // the columns are in another order: compare nothing by hand
                    }
                } elseif ($mine) {
                    yield rtrim($line, "\n");
                }
            }
        } finally {
            fclose($in);
        }
    }

    /** @return array<string, array{int, int}> each table in a backup's data: how many rows, and a sum of them all */
    private function sums(string $file): array
    {
        $in = fopen($file, 'rb') ?: throw new RuntimeException('The backup’s data can’t be read.');
        $out = [];
        $table = '';
        while (($line = fgets($in)) !== false) {
            if (str_starts_with($line, '{')) { // a row is a list, so it starts with [
                $table = (string) json_decode($line, true, 512, JSON_THROW_ON_ERROR)['table'];
                $out[$table] = [0, 0];
            } else {
                $out[$table] = self::add($out[$table], rtrim($line, "\n"));
            }
        }
        fclose($in);

        return $out;
    }

    /**
     * The same whatever order the rows come in.
     *
     * @param  array{int, int}  $sum
     * @return array{int, int}
     */
    private static function add(array $sum, string $line): array
    {
        return [$sum[0] + 1, ($sum[1] + (int) hexdec(substr(hash('sha256', $line), 0, 15))) & 0xFFFFFFFFFFFFFFF];
    }

    /** @param list<array<string, mixed>> $rows */
    private function insert(?string $table, array $rows): int
    {
        if ($table === null || $rows === []) {
            return 0;
        }
        $this->db->table($table)->insert($rows);

        return count($rows);
    }

    /** Values that aren't valid UTF-8 (a binary column) travel as base64. */
    private static function encode(mixed $v): mixed
    {
        return is_string($v) && ! mb_check_encoding($v, 'UTF-8') ? ['$b64' => base64_encode($v)] : $v;
    }

    private static function decode(mixed $v): mixed
    {
        return is_array($v) && isset($v['$b64']) ? base64_decode((string) $v['$b64'], true) : $v;
    }

    /**
     * This site's tables (its prefix only, when it shares a database), parents before children, so rows load
     * without breaking a foreign key.
     *
     * @return list<string> names without the prefix
     */
    public function tables(): array
    {
        $deps = $this->parents();
        $ordered = [];
        $visit = function (string $n, array $stack = []) use (&$visit, &$ordered, $deps) {
            if (in_array($n, $ordered, true) || in_array($n, $stack, true)) {
                return;
            }
            foreach ($deps[$n] as $p) {
                $visit($p, [...$stack, $n]);
            }
            $ordered[] = $n;
        };
        foreach (array_keys($deps) as $n) {
            $visit($n);
        }

        return $ordered;
    }

    /**
     * A site without a table prefix takes every table in its database for its own. These aren't, as far as anybody can tell: no
     * migration of Forumwright's or of an extension here makes them, so another program did. They're in every backup, and a
     * restore stops at them. With a prefix there are none: the prefix says whose a table is.
     *
     * @return list<string>
     */
    public function strangers(): array
    {
        if ($this->db->getTablePrefix() !== '') {
            return [];
        }
        $ours = ['migrations' => true];
        foreach ($this->migrationFiles() as $file) {
            preg_match_all('/(?:Schema::|->)(?:create|rename)\(\s*([\'"])(\w+)\1(?:\s*,\s*([\'"])(\w+)\3)?/', (string) file_get_contents($file), $m);
            $ours += array_fill_keys(array_filter([...$m[2], ...$m[4]]), true);
        }

        // (SQLite changes a table by copying it: a copy that a cut-off restore left is ours.)
        return array_values(array_filter($this->names(), fn (string $t) => ! isset($ours[$t]) && ! (str_starts_with($t, '__temp__') && isset($ours[substr($t, 8)]))));
    }

    /** @param list<string> $tables */
    private static function named(array $tables): string
    {
        return implode(', ', array_slice($tables, 0, 4)).(count($tables) > 4 ? ' and '.(count($tables) - 4).' more' : '');
    }

    /** @return list<string> every table with this site's prefix, without it: with no prefix, every table in the database */
    private function names(): array
    {
        $prefix = $this->db->getTablePrefix();
        // Without a name this lists every database the user can see, a neighbor's too.
        $current = match ($this->db->getDriverName()) {
            'pgsql' => (string) ($this->db->selectOne('select current_schema() as s')->s ?? 'public'),
            'mysql', 'mariadb' => $this->db->getDatabaseName(),
            default => null,
        };
        $names = [];
        foreach ($this->db->getSchemaBuilder()->getTables($current) as $t) {
            if ($prefix !== '' && ! str_starts_with($t['name'], $prefix)) {
                continue;
            }
            $names[] = substr($t['name'], strlen($prefix));
        }
        sort($names);

        return $names;
    }

    /** @return list<string> tables() without the ones this restore leaves alone */
    private function own(): array
    {
        return array_values(array_diff($this->tables(), $this->leave));
    }

    /** @return array<string, list<string>> each of this site's tables => the ones its foreign keys point at */
    private function parents(): array
    {
        $prefix = $this->db->getTablePrefix();
        $schema = $this->db->getSchemaBuilder();
        $names = $this->names();
        $deps = [];
        foreach ($names as $n) {
            $deps[$n] = array_values(array_filter(array_map(fn ($fk) => substr((string) $fk['foreign_table'], strlen($prefix)), $schema->getForeignKeys($n)),
                fn ($p) => $p !== $n && in_array($p, $names, true)));
        }

        return $deps;
    }

    /** This site's tables (its prefix only), children before parents. */
    private function dropOwnTables(): void
    {
        Schema::disableForeignKeyConstraints();
        try {
            foreach (array_reverse($this->own()) as $t) {
                Schema::dropIfExists($t);
            }
            // SQLite changes a table by copying it. A restore that was cut off in that moment leaves the copy.
            foreach ($this->db->getDriverName() === 'sqlite' ? Schema::getTables() : [] as $t) {
                if (str_starts_with($t['name'], '__temp__'.$this->db->getTablePrefix())) {
                    $this->db->statement('drop table "'.$t['name'].'"');
                }
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }

    /** PostgreSQL's id counters move past the restored rows, or the next new row would clash. */
    private function resetSequences(): void
    {
        if ($this->db->getDriverName() !== 'pgsql') {
            return;
        }
        $prefix = $this->db->getTablePrefix();
        foreach ($this->own() as $t) {
            if (! in_array('id', array_column($this->db->getSchemaBuilder()->getColumns($t), 'name'), true)) {
                continue;
            }
            $q = $this->db->getQueryGrammar()->wrapTable($t);
            $seq = $this->db->selectOne('select pg_get_serial_sequence(?, ?) as s', [$prefix.$t, 'id'])->s ?? null;
            if ($seq) {
                $this->db->statement("select setval(?, coalesce((select max(id) from {$q}), 0) + 1, false)", [$seq]);
            }
        }
    }

    /** Copies of the migrations extensions ran here, so their tables can be rebuilt after an extension's files are gone. */
    public static function migrationsDir(): string
    {
        return storage_path('app/private/extension-migrations');
    }

    public function keepExtensionMigrations(): void
    {
        $ran = array_flip($this->db->table('migrations')->pluck('migration')->all());
        foreach ($this->extensionMigrationPaths() as $path) {
            foreach (glob($path.'/*.php') ?: [] as $file) {
                if (! isset($ran[basename($file, '.php')])) {
                    continue;
                }
                @mkdir(self::migrationsDir(), 0700, true);
                if (! copy($file, self::migrationsDir().'/'.basename($file))) {
                    throw new RuntimeException('An extension’s database files couldn’t be kept with the backup (is the disk full?).');
                }
            }
        }
    }

    /** @return list<string> every extension here, on or off: its tables are in the backup either way */
    private function extensionMigrationPaths(): array
    {
        return array_values(array_map(fn (Extension $e) => $e->path.'/database/migrations', app(ExtensionManager::class)->all()));
    }

    /** @return array<string, string> migration name => its file: Forumwright's own, then each extension's, then the kept copies */
    private function migrationFiles(): array
    {
        $out = [];
        foreach ([...app('migrator')->paths(), database_path('migrations'), ...$this->extensionMigrationPaths(), self::migrationsDir()] as $p) {
            foreach (glob(rtrim((string) $p, '/').'/*.php') ?: [] as $f) {
                $out[basename($f, '.php')] ??= (string) realpath($f);
            }
        }

        return $out;
    }

    /** @return list<string> paths under storage/app */
    private function fileList(): array
    {
        $root = storage_path('app');
        $out = [];
        foreach (['private', 'public'] as $top) {
            if (! is_dir($root.'/'.$top)) {
                continue;
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/'.$top, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                $rel = substr((string) $f->getPathname(), strlen($root) + 1);
                if (! $f->isFile() || $f->getFilename() === '.gitignore' || $this->isDatabase($rel) || array_filter(self::SKIP_DIRS, fn ($d) => str_starts_with($rel, $d.'/')) !== []) {
                    continue;
                }
                $out[] = $rel;
            }
        }

        return $out;
    }

    /**
     * The database's own file, where it is one (SQLite keeps it in storage/app/private), and what SQLite writes beside it. Its
     * rows are in the backup as rows. A copy of the file would be put back over them after they were loaded, with the door and
     * everything else as it stood in the copy.
     */
    private function isDatabase(string $rel): bool
    {
        $files = [storage_path('app/private/forumwright.sqlite')]; // where the setup puts it, whatever this site uses now
        if ($this->db->getDriverName() === 'sqlite') {
            $files[] = (string) $this->db->getDatabaseName();
        }
        $is = mb_strtolower(mb_strtoupper(storage_path('app/'.$rel)));
        foreach ($files as $file) {
            $file = mb_strtolower(mb_strtoupper($file));
            if (in_array($is, [$file, $file.'-wal', $file.'-shm', $file.'-journal'], true)) {
                return true;
            }
        }

        return false;
    }

    private function restoreFiles(ZipArchive $zip): int
    {
        $n = 0;
        $root = realpath(storage_path('app')) ?: storage_path('app');
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if (! str_starts_with($name, 'files/') || str_ends_with($name, '/')) {
                continue;
            }
            $rel = substr($name, 6);
            // Never outside storage/app, never into the folders backups skip, never over the database that was just filled.
            if (! self::restorable($rel) || $this->isDatabase($rel)) {
                continue;
            }
            $dest = $root.'/'.$rel;
            @mkdir(dirname($dest), 0775, true);
            $src = $zip->getStream($name);
            if ($src === false) {
                continue;
            }
            $out = fopen($dest, 'wb');
            if ($out !== false) {
                stream_copy_to_stream($src, $out);
                fclose($out);
                $n++;
            }
            fclose($src);
        }

        return $n;
    }

    /**
     * The name as the disk will read it: "private/./updates" and "private//Updates" are the updates folder too, and so is
     * "private/updateſ" on a disk that takes "A" for "a". Under public/, which the web server hands out, nothing it would run
     * or take orders from: an upload is never a program, whatever a file from somewhere else says.
     */
    private static function restorable(string $rel): bool
    {
        if (str_contains($rel, '\\') || str_contains($rel, "\0") || array_intersect(explode('/', $rel), ['', '.', '..']) !== []) {
            return false;
        }
        $name = mb_strtolower(mb_strtoupper($rel)); // up first: "ſ" and "ı" are small letters already, and "S" and "I" in capitals

        return preg_match('~^(private|public)/~', $rel) === 1
            && array_filter(self::SKIP_DIRS, fn ($d) => str_starts_with($name, $d.'/')) === []
            && (! str_starts_with($rel, 'public/') || preg_match('~/\.|\.(?:php\d*|phtml|pht|phar)(?:\.|$)~', $name) !== 1);
    }

    /** Where the extension list of the last restored backup waits, when this copy hasn't got those extensions. */
    public static function extensionsFolder(): string
    {
        return Job::dir().'/from-backup';
    }

    private function keepExtensionList(ZipArchive $zip): void
    {
        $lock = $zip->getFromName('extensions/composer.lock');
        $list = $zip->getFromName('extensions/composer.json');
        if ($lock === false || $list === false || Sets::current() !== null) {
            return;
        }
        @mkdir(self::extensionsFolder(), 0700, true);
        file_put_contents(self::extensionsFolder().'/composer.lock', $lock);
        file_put_contents(self::extensionsFolder().'/composer.json', $list);
    }

    private function removeTree(string $dir): void
    {
        if (! is_dir($dir) || ! str_starts_with(realpath($dir) ?: '', realpath(self::dir()) ?: "\0")) {
            return;
        }
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) {
            $f->isDir() ? @rmdir((string) $f->getPathname()) : @unlink((string) $f->getPathname());
        }
        @rmdir($dir);
    }
}
