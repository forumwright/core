<?php

namespace Forumwright\Update;

use Forumwright\Backup\Backups;
use Forumwright\Extensions\Job;
use Forumwright\Support\SafeFile;
use Forumwright\Support\TimeLimit;
use Illuminate\Foundation\Http\MaintenanceModeBypassCookie;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\Cookie;
use Throwable;
use ZipArchive;

/**
 * One-click updates for a zip install, in three parts so a broken release can never strand the site:
 *  1. prepare() (this code): download, check size + sha256 against the signed release, unpack, write the plan,
 *     put the site in maintenance (the admin keeps a bypass cookie) and drop the runner page in public/.
 *  2. The runner (plain PHP, no framework): moves the old code into a backup and the new code into place, then asks…
 *  3. finish() (the NEW code): database updates, caches cleared, a health check. If that request fails in any way,
 *     the database goes back to the backup taken in step 1 and the runner puts the old code back by itself, so old
 *     code never runs on a newer database. Until the database is known to be back, the site stays closed and the runner
 *     offers to try again from the same backup. The code backup stays for Undo until the next update.
 * Undo puts the code back only: restoring the database would erase everything posted since the update (migrations
 * from beta on never break the release before). The database backup from before the update stays in Admin → Backups.
 * Never touched: storage/ (uploads, settings), .env, extensions/.
 */
final class Updater
{
    /** Top-level items an update never replaces. */
    public const KEEP = ['storage', '.env', 'extensions'];

    /** @var resource|null */
    private static $lock;

    public static function dir(): string
    {
        return storage_path('app/private/updates');
    }

    /** @return array<string, mixed> */
    public static function state(): array
    {
        $file = self::dir().'/state.json';
        $s = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return is_array($s) ? $s : [];
    }

    /** @param array<string, mixed> $state */
    public static function save(array $state): void
    {
        @mkdir(self::dir(), 0775, true);
        SafeFile::put(self::dir().'/state.json', (string) json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    /**
     * What stops an update here, or null.
     *
     * @param  array<string, mixed>|null  $release
     */
    public static function blocker(?array $release): ?string
    {
        if (! Updates::oneClick()) {
            return match (Updates::kind()) {
                'composer' => 'This site was installed with Composer. In its folder, run: composer update forumwright/core -W',
                'docker' => 'This copy runs in Docker: update it with docker compose pull, then docker compose up -d.',
                'source' => 'This is a development copy (a git checkout): update it with git.',
                default => 'We can’t tell how this copy was installed, so it isn’t updated from here.',
            };
        }
        if ($release === null) {
            return 'No newer release.';
        }
        if (version_compare(PHP_VERSION, $release['min_php'], '<')) {
            return 'This release needs PHP '.$release['min_php'].' or newer; '.(Updates::kind() === 'docker'
                ? 'this container has '.PHP_VERSION.'. PHP comes with the image: run docker compose pull, then docker compose up -d.' : 'this server has '.PHP_VERSION.'.');
        }
        if (! class_exists(ZipArchive::class)) {
            return 'PHP’s zip extension is needed to unpack updates.';
        }
        foreach (['', 'public', 'vendor', 'bootstrap'] as $d) {
            if (! is_writable(base_path($d))) {
                return 'The web server can’t write to '.($d === '' ? 'the site’s main folder' : $d).'/: give it write access to update in one click.';
            }
        }
        if (Job::active() && Job::idle() < 90) {
            return 'An extension is being installed or changed: wait until that’s done.';
        }

        return self::unfinished();
    }

    /** What an earlier update, undo or restore still has to finish first, or null. */
    public static function unfinished(): ?string
    {
        if (in_array(self::state()['status'] ?? null, ['ready', 'swapped', 'undo'], true) && (time() - (int) (self::state()['started_at'] ?? 0)) < 900) {
            return 'An update is already running.';
        }
        // A new one would clear the only copy of what the last one hasn't put back yet.
        if (self::databaseIsOut() || Backups::unfinished() !== null) {
            return 'The database isn’t fully back yet after the last update or restore. That comes first: see Admin → Backups.';
        }
        if (self::filesAreOut()) {
            return 'The last update or undo was cut off while files were moving. Open its page again (it’s in your browser’s history): it goes on from there.';
        }

        return null;
    }

    /**
     * Steps 1: returns the runner's address and the cookie that lets the admin past maintenance.
     *
     * @param  array{version: string, zip: array{url: string, sha256: string, size: int}, min_php: string}  $release
     * @return array{url: string, cookie: Cookie}
     */
    public static function prepare(array $release): array
    {
        if ($why = self::blocker($release)) {
            throw new RuntimeException($why);
        }
        TimeLimit::raise(600);
        $dir = self::dir();
        self::clear($dir.'/new');
        self::clear($dir.'/failed');
        if (is_dir($dir.'/failed') || is_dir($dir.'/new')) {
            throw new RuntimeException('What an earlier update left in storage/app/private/updates couldn’t be removed: nothing was changed. Delete the folders “new” and “failed” there, then try again.');
        }
        @mkdir($dir, 0775, true);
        $zip = $dir.'/download.zip';
        try {
            Http::timeout(300)->sink($zip)->get($release['zip']['url'])->throw();
        } catch (Throwable $e) {
            @unlink($zip);
            throw $e;
        }
        if (($release['zip']['size'] > 0 && filesize($zip) !== $release['zip']['size']) || ! hash_equals($release['zip']['sha256'], (string) hash_file('sha256', $zip))) {
            @unlink($zip);
            throw new RuntimeException('The download doesn’t match the signed release (size or checksum): nothing was changed.');
        }
        $archive = new ZipArchive;
        try {
            $whole = $archive->open($zip) === true && $archive->extractTo($dir.'/new');
        } catch (Throwable) {
            $whole = false; // PHP's own warning about a full disk arrives as an exception
        }
        @unlink($zip);
        if (! $whole) {
            self::clear($dir.'/new'); // or a full disk stays full, and the site can't write either
            throw new RuntimeException('The release zip couldn’t be unpacked: nothing was changed. Is the disk full?');
        }
        $archive->close();
        $root = $dir.'/new/forumwright';
        if (trim((string) @file_get_contents($root.'/VERSION')) !== $release['version'] || ! is_file($root.'/vendor/autoload.php')) {
            throw new RuntimeException('The release zip isn’t a complete Forumwright '.$release['version'].': nothing was changed.');
        }
        $items = array_values(array_diff(scandir($root) ?: [], ['.', '..', ...self::KEEP]));
        // The database as it is now, before anything changes: if the new release's database updates fail, it comes back.
        // Uploads aren't in it: an update never touches storage/.
        try {
            $dbBackup = app(Backups::class)->create('before-update', false);
        } catch (Throwable $e) {
            throw new RuntimeException('The database couldn’t be backed up first, so nothing was changed: '.$e->getMessage());
        }
        $token = Str::random(40);
        $backup = $dir.'/backup';
        self::clear($backup);
        if (is_dir($backup)) {
            throw new RuntimeException('The files kept from the last update couldn’t be removed: nothing was changed. Delete the folder “backup” in storage/app/private/updates, then try again.');
        }
        self::save([
            'status' => 'ready', 'token' => hash('sha256', $token), 'from' => Updates::current(), 'to' => $release['version'],
            'base' => base_path(), 'new' => $root, 'backup' => $backup, 'failed' => $dir.'/failed', 'items' => $items, 'started_at' => time(), 'db_backup' => $dbBackup,
        ]);
        $runner = 'fw-update-'.substr(hash('sha256', $token), 0, 16).'.php';
        self::writeRunner(public_path($runner), self::dir().'/state.json');
        $secret = Str::random(32);
        self::maintenanceReady($secret);

        return ['url' => url('/'.$runner).'?token='.$token, 'cookie' => MaintenanceModeBypassCookie::create($secret)];
    }

    /**
     * Undo: the same runner, putting the backup back.
     *
     * @return array{url: string, cookie: Cookie}
     */
    public static function prepareUndo(): array
    {
        $s = self::state();
        if (! self::canUndo()) {
            throw new RuntimeException('There’s no update to undo.');
        }
        if (Backups::unfinished() !== null) {
            throw new RuntimeException('The database isn’t fully back yet after the last restore. That comes first: see Admin → Backups.'); // the older version may not know to stay closed
        }
        self::clear(self::dir().'/failed');
        $token = Str::random(40);
        self::save(['status' => 'undo', 'token' => hash('sha256', $token), 'started_at' => time()] + array_diff_key($s, ['undo_failed' => 1, 'pages_left' => 1]));
        self::restartWorkers(); // now: after it, the older version is back and doesn't know that there was an undo
        $runner = 'fw-update-'.substr(hash('sha256', $token), 0, 16).'.php';
        self::writeRunner(public_path($runner), self::dir().'/state.json');
        $secret = Str::random(32);
        self::maintenanceReady($secret);

        return ['url' => url('/'.$runner).'?token='.$token.'&undo=1', 'cookie' => MaintenanceModeBypassCookie::create($secret)];
    }

    /** Whether the version before is still here, and what runs is the code it would go back into (Docker can run the image's own). */
    public static function canUndo(): bool
    {
        $s = self::state();

        return ($s['status'] ?? null) === 'done' && is_dir((string) ($s['backup'] ?? '')) && realpath((string) ($s['base'] ?? '')) === realpath(base_path());
    }

    /** Whether an update waits for its last step with this token; throws when none does. */
    public static function expects(string $token): void
    {
        $s = self::state();
        if (($s['status'] ?? null) !== 'swapped' || ! hash_equals((string) ($s['token'] ?? ''), hash('sha256', $token))) {
            throw new RuntimeException('No update is waiting for this step.');
        }
        if (self::filesAreOut()) {
            throw new RuntimeException('The previous version is on its way back.'); // half of each version: never on the database
        }
    }

    /** The last step was cut off (out of time or memory, usually): the old code is coming back, so its database does first. */
    public static function stopped(): void
    {
        TimeLimit::raise(600);
        self::putDatabaseBack();
        self::save(['finish_failed' => 'The server stopped it before it was done.'] + self::state());
    }

    /**
     * Whether an update's last step changed the database and it isn't back yet. The runner asks the same before it opens the
     * site: only a database that's known to be back counts, so a step that died without a word keeps the site closed.
     */
    public static function databaseIsOut(): bool
    {
        $s = self::state();

        return ($s['status'] ?? null) === 'swapped' && ! empty($s['migrating']) && ($s['db_backup'] ?? '') !== '' && empty($s['db_restored']);
    }

    /**
     * Whether an update or an undo stopped while files were changing places, so the site has some of each version. Where the files
     * are says so, as in the runner (fw_moved, fw_going_back).
     */
    public static function filesAreOut(): bool
    {
        $s = self::state();
        $status = $s['status'] ?? null;
        if (! in_array($status, ['ready', 'swapped', 'undo'], true)) {
            return false;
        }
        $there = fn (string $in, string $item): bool => file_exists($s[$in].'/'.$item) || is_link($s[$in].'/'.$item);
        foreach ($s['items'] ?? [] as $item) {
            if ($status === 'ready' && (! $there('new', $item) || ($there('backup', $item) && ! $there('base', $item)))) {
                return true;
            }
            if ($status !== 'ready' && $there('failed', $item) && (! $there('backup', $item) || ! $there('base', $item))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether an update began on the database and nobody is at work on it now. Its page opens the site again, with either the
     * update done or the previous version back.
     */
    public static function stoppedHalfway(): bool
    {
        $s = self::state();

        return ($s['status'] ?? null) === 'swapped' && ! empty($s['migrating']) && ! Backups::held(self::dir().'/finish.lock');
    }

    /** For the page visitors see: the update stopped, and its own page is what opens the site again. */
    public static function waitsForItsPage(): bool
    {
        $s = self::state();

        return ($s['status'] ?? null) === 'swapped' && (isset($s['finish_failed']) || time() - (int) @filemtime(self::dir().'/state.json') > 300);
    }

    /** A last step that has begun, hasn't said it failed, and was heard of within five minutes. */
    private static function showsLife(): bool
    {
        $s = self::state();
        clearstatcache();

        return ! empty($s['migrating']) && ! isset($s['finish_failed']) && time() - (int) @filemtime(self::dir().'/finish.lock') <= 300;
    }

    /** The scheduler's turn: a last step nobody finished, and quiet for five minutes. */
    public static function abandoned(): bool
    {
        return self::databaseIsOut() && time() - (int) @filemtime(self::dir().'/state.json') > 300 && ! Backups::held(self::dir().'/finish.lock');
    }

    /** Put the database from before the update back, if it isn't yet. Safe to ask again: every try starts from the same backup. */
    public static function putDatabaseBack(): bool
    {
        if (self::databaseIsOut()) {
            self::restoreDatabase(self::state());
        }

        return ! self::databaseIsOut();
    }

    /** The last step is still at work: the runner reads how long ago that was from the file's own time. */
    public static function alive(): void
    {
        if (is_file($file = self::dir().'/state.json')) {
            @touch($file);
        }
        if (self::$lock !== null) { // only the one that has its turn, not a second one that asks
            @touch(self::dir().'/finish.lock');
        }
    }

    /**
     * Step 3, in the new code: anything thrown here makes the runner roll back.
     *
     * @return array{version: string}
     */
    public static function finish(string $token): array
    {
        self::expects($token);
        $lock = @fopen(self::dir().'/finish.lock', 'c');
        $others = 0;
        $locked = $lock !== false && @flock($lock, LOCK_EX | LOCK_NB, $others);
        // Some network disks have no locks at all: there, a last step that gave a sign of life within five minutes is at work.
        if ($lock === false || $others === 1 || (! $locked && self::showsLife())) {
            throw new StillAtWork('The last step is still at work.');
        }
        self::$lock = $lock; // when PHP is cut off, stopped() still has it
        self::alive();
        try {
            return self::lastStep();
        } finally {
            fclose(self::$lock);
            self::$lock = null;
        }
    }

    /** @return array{version: string} */
    private static function lastStep(): array
    {
        $s = self::state();
        if (! empty($s['migrating'])) {
            // Asked again after a last step that failed or was cut off: never the update once more, only the way back.
            $why = (string) ($s['finish_failed'] ?? 'The server stopped it before it was done.');
            self::save(array_diff_key($s, ['finish_failed' => 1]));
            self::putDatabaseBack();
            self::save(['finish_failed' => $why] + self::state());
            throw new RuntimeException($why);
        }
        if (Updates::current() !== ($s['to'] ?? null)) {
            throw new RuntimeException('The new files aren’t in place.');
        }
        @unlink(storage_path('framework/fw-wait.json')); // all new code from here on: the site's own maintenance page can say more
        self::renewRunners();
        self::save($s = ['migrating' => true] + $s); // from here on the site only opens with the update done or the database back
        try {
            Artisan::call('migrate', ['--force' => true]);
            if ((self::state()['status'] ?? null) !== 'swapped') {
                // The page gave up waiting and put the previous version back while the database was still at work.
                throw new RuntimeException('This took longer than the server waits for a page, so the previous version was put back.');
            }
            foreach (['config:clear', 'route:clear', 'view:clear', 'event:clear'] as $command) {
                Artisan::call($command);
            }
            try {
                Artisan::call('storage:link');
            } catch (Throwable) {
                // Already linked, or symlinks aren't allowed here (the README covers it).
            }
            self::restartWorkers(); // while the site is closed they rest, so none does a job with half of each version
            // Out of maintenance first: during it /up answers 503. If the check fails, the runner rolls back anyway.
            Artisan::call('up');
            self::healthCheck();
        } catch (Throwable $e) {
            // The old code is coming back (the runner does that when this fails): its database comes back first.
            self::restoreDatabase(self::state() + $s);
            self::save(['finish_failed' => Backups::plainly($e)] + self::state());
            throw $e;
        }
        self::save(['status' => 'done', 'finished_at' => time(), 'token' => null, 'migrating' => false] + $s);
        try {
            app(Backups::class)->prune(nightly: PHP_INT_MAX, updates: 2);
        } catch (Throwable $e) {
            report($e); // the update is done, whatever happens to the old backups
        }
        foreach (glob(public_path('fw-update-*.php')) ?: [] as $runner) {
            @unlink($runner);
        }

        return ['version' => (string) $s['to']];
    }

    /** @param array<string, mixed> $s */
    private static function restoreDatabase(array $s): void
    {
        $name = (string) ($s['db_backup'] ?? '');
        if ($name === '') {
            return;
        }
        try {
            $swapped = ($s['status'] ?? null) === 'swapped';
            if ($swapped) {
                Artisan::call('down', ['--retry' => 30]); // stays closed: the runner opens it once the old files are back too
            }
            // Back in use already: what was written since is kept in a backup of its own.
            // Another program's tables in the same database have nothing to do with this: they're left as they are, and nobody is asked.
            app(Backups::class)->restore($name, safetyBackup: ! $swapped, catchUp: false, strangers: Backups::LEAVE);
            self::save(['db_restored' => $name] + array_diff_key($s, ['db_restore_failed' => 1]));
        } catch (Throwable $e) {
            // The runner reads it: the site stays closed, and the owner is told why and from which backup to try again.
            try {
                self::save(['db_restore_failed' => Backups::plainly($e)] + $s);
            } catch (Throwable) {
                // No room even for that. Without db_restored the site stays closed all the same.
            }
        }
    }

    /** The site's pages render with the new code (asked over HTTP; a host that blocks that is trusted to this request). */
    private static function healthCheck(): void
    {
        // Our Docker image has its web server beside PHP, and often no way to its own public address.
        $docker = Updates::kind() === 'docker';
        try {
            $response = Http::timeout(15)->withoutRedirecting()->withHeaders($docker ? ['Host' => (string) parse_url(url('/'), PHP_URL_HOST)] : [])
                ->get($docker ? 'http://127.0.0.1:8080/up' : url('/up'));
        } catch (Throwable) {
            return;
        }
        if ($response->serverError()) {
            throw new RuntimeException('The site’s health check failed after the update ('.$response->status().').');
        }
    }

    /** Workers keep the code in memory from the moment they start. */
    private static function restartWorkers(): void
    {
        try {
            Artisan::call('queue:restart');
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Maintenance, made but not on yet: the runner turns it on with its first move. If the browser never gets there (the
     * host stopped waiting for this page, or the tab was closed), the site just stays as it is.
     */
    private static function maintenanceReady(string $secret): void
    {
        Artisan::call('down', ['--secret' => $secret, '--retry' => 30]);
        foreach (['down', 'maintenance.php'] as $f) {
            if (is_file($from = storage_path('framework/'.$f))) {
                rename($from, self::dir().'/'.$f);
            }
        }
        // For the moment the files change places: the runner shows this copy, without any of the site's code.
        SafeFile::put(self::dir().'/closed.html', view('errors.503')->render());
    }

    private static function writeRunner(string $path, string $stateFile): void
    {
        $template = (string) file_get_contents(dirname(__DIR__, 2).'/resources/update/runner.php');
        SafeFile::put($path, str_replace('__FW_STATE_FILE__', var_export($stateFile, true), $template));
    }

    /** The runner was written by the version being replaced. From here on it goes by this version's rules for opening the site. */
    private static function renewRunners(): void
    {
        foreach (glob(public_path('fw-update-*.php')) ?: [] as $runner) {
            self::writeRunner($runner, self::dir().'/state.json');
            if (function_exists('opcache_invalidate')) {
                @opcache_invalidate($runner, true);
            }
        }
    }

    /** Remove a folder this class made (only ever under storage/app/private/updates). */
    private static function clear(string $path): void
    {
        $root = realpath(self::dir());
        $real = realpath($path);
        if ($root === false || $real === false || ! str_starts_with($real, $root.DIRECTORY_SEPARATOR)) {
            return;
        }
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($real, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) {
            $f->isDir() && ! $f->isLink() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($real);
    }
}
