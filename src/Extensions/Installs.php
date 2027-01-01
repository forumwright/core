<?php

namespace Forumwright\Extensions;

use Forumwright\Access\AuditLog;
use Forumwright\Backup\Backups;
use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Forumwright\Support\TimeLimit;
use Forumwright\Update\Updater;
use Illuminate\Container\Container;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Query\Builder as Rows;
use Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Installs, updates, removes and turns on extensions, one small step per request, all inside PHP: it works where a host
 * switches off every way to start a program.
 *
 *  1. resolve, fetch, autoload: a complete new set is built in a new folder. Nothing live is touched.
 *  2. try: this request alone starts the new set. An extension that breaks is found here, before any visitor meets it.
 *  3. apply: again this request alone. When the database has to change: maintenance, backup, migrations. Then the pointer
 *     moves. New code never meets old tables, and old code never meets new ones (but for undoLast(), which says so).
 *  4. check: the first normal request of the new set. Maintenance ends when it passes.
 *
 * Every step is safe to repeat, and whatever fails puts back the pointer, the database and what was on. There is one
 * exception: once visitors could use a set that changed the database, it's never taken back, because their rows would go
 * with it. If it turns out not to work after that, the extension is turned off and its tables stay.
 */
final class Installs
{
    /** Each extension's tables, columns and migrations, kept while its data is: id => {package, tables, columns, migrations}. */
    public const DATA_KEY = 'extensions.data';

    /** A job that waits for a browser this long has lost it. */
    private const GONE_AFTER = 90;

    /** Bytes free before a change may begin. */
    private const ROOM = 20_000_000;

    public function __construct(private readonly Application $app, private readonly Settings $settings, private readonly ExtensionManager $manager, private readonly Backups $backups, private readonly Builder $builder, private readonly AuditLog $log) {}

    /** Why nothing can be changed right now, or null. */
    public function blocker(): ?string
    {
        if (Job::active() && Job::idle() < self::GONE_AFTER) {
            return 'Another extension change is still running.';
        }
        if (($why = Updater::unfinished()) !== null) {
            return $why;
        }
        if (config('forumwright.safe_mode')) {
            return 'FW_SAFE_MODE is on in the .env file, so no extension can be tried. Turn off the one that causes trouble, take that line out, and try again.';
        }

        return Sets::exposed() ? 'This server shows the storage folder to anyone who asks for it. Point the web address at the public folder first.' : null;
    }

    /** @return string the job's one-time token: whoever has it may ask for the next step */
    public function install(string $package, string $constraint = '*', bool $turnOn = true): string
    {
        return $this->start('install', [$package], function () use ($package, $constraint, $turnOn): array {
            $require = $this->required();
            if (isset($require[$package])) {
                throw new Refused($package.' is installed already.');
            }

            return ['phase' => 'resolve', 'require' => [$package => $constraint] + $require, 'only' => [$package], 'enable' => array_values(array_unique([...$this->on(), ...($turnOn ? [Sets::idFor($package)] : [])]))]; // it may be on from a folder
        });
    }

    /** @param list<string> $packages none means all */
    public function update(array $packages = []): string
    {
        return $this->start('update', $packages, function () use ($packages): array {
            $require = $this->required();
            if ($require === [] || array_diff($packages, array_keys($require)) !== []) {
                throw new Refused('That extension isn’t installed.');
            }

            return ['phase' => 'resolve', 'require' => $require, 'only' => $packages ?: null, 'enable' => $this->on()];
        });
    }

    public function remove(string $package, bool $withData = false): string
    {
        return $this->start('remove', [$package], function () use ($package, $withData): array {
            $this->noteFolders(Sets::idFor($package));
            $require = $this->required();
            if (! isset($require[$package])) {
                throw new Refused('That extension isn’t installed.');
            }
            unset($require[$package]);
            $id = Sets::idFor($package);

            return ['phase' => 'resolve', 'require' => $require, 'only' => [$package], 'enable' => array_values(array_diff($this->on(), [$id])), 'erase' => $withData ? $id : null];
        });
    }

    /** While its code can still say it. */
    private function noteFolders(string $id): void
    {
        $extension = $this->manager->running()[$id] ?? null;
        $data = $this->data();
        if ($extension !== null && isset($data[$id]) && ($folders = Remembered::folders($extension)) !== []) {
            $this->settings->set(self::DATA_KEY, [$id => ['folders' => $folders] + $data[$id]] + $data);
        }
    }

    /** What an extension that isn't here anymore left behind: its tables go. */
    public function eraseData(string $id): string
    {
        return $this->start('erase-data', [$id], function () use ($id): array {
            if (! isset($this->data()[$id])) {
                throw new Refused('There’s nothing left of “'.$id.'”.');
            }
            if (isset($this->manager->all()[$id])) {
                throw new Refused('It’s still installed: remove it together with its data.');
            }

            return ['phase' => 'try', 'set' => Sets::current(), 'enable' => $this->on(), 'erase' => $id];
        });
    }

    public function turnOn(string ...$ids): string
    {
        return $this->start('turn-on', array_values($ids), function () use ($ids): array {
            foreach ($ids as $id) {
                $extension = $this->manager->all()[$id] ?? throw new Refused('There’s no extension “'.$id.'” here.');
                if (($why = $this->manager->incompatibility($extension)) !== null) {
                    throw new Refused($why);
                }
            }

            return ['phase' => 'try', 'set' => Sets::current(), 'enable' => array_values(array_unique([...$this->on(), ...$ids]))];
        });
    }

    /**
     * Needs no steps: nothing new runs.
     *
     * @param  string  $where  said behind it in the log, when it wasn't on the extensions page
     */
    public function turnOff(string $id, string $where = ''): void
    {
        $was = in_array($id, $this->manager->enabledIds(), true);
        $cached = $this->forgetRoutes(); // first: once it's off, a cached address of its own leads nowhere (an error 500)
        $this->manager->disable($id);
        if ($was) {
            $me = auth()->user();
            $this->log->record($me instanceof User ? $me : null, 'extension.turn-off', details: ['changed' => [['name' => $this->nameOf($id)]]] + ($where === '' ? [] : ['message' => $where]));
        }
        if ($cached) {
            $this->cacheRoutes();
        }
        $this->restartWorkers();
    }

    /**
     * Back to the set before the last change. What members made since stays, and so do the tables: here, and only here, the
     * older version of an extension runs on the tables of the newer one. The screen says so before the owner chooses it.
     */
    public function undoLast(): string
    {
        return $this->start('undo-last', [], function (): array {
            $was = Sets::previous() ?? throw new Refused('There’s nothing to undo.');
            $there = [...array_keys(Sets::extensions($was)), ...array_keys(array_filter($this->manager->all(), fn (Extension $e) => $e->source !== 'installed'))];

            return ['phase' => 'try', 'set' => $was, 'enable' => array_values(array_intersect($this->on(), $there))];
        });
    }

    /** Build the set a restored backup had: the backup brings the list and the data, not the code. */
    public function rebuild(): string
    {
        return $this->start('rebuild', [], function (): array {
            $list = Disk::read(Backups::extensionsFolder().'/composer.json');
            if (($list['require'] ?? []) === []) {
                throw new Refused('The last restored backup had no extensions.');
            }

            return ['phase' => 'resolve', 'require' => $list['require'], 'only' => [], 'lock' => Backups::extensionsFolder().'/composer.lock', 'enable' => $this->manager->enabledIds()];
        });
    }

    /**
     * @param  list<string>  $what
     * @param  callable(): array<string, mixed>  $plan  asked only when nothing else is going on any more
     */
    private function start(string $kind, array $what, callable $plan): string
    {
        if (($free = Disk::free()) !== null && $free < self::ROOM) {
            throw new Refused('The server’s disk is almost full: only '.round($free / 1e6, 1).' MB is free, and a change needs at least '.(int) (self::ROOM / 1e6).' MB.');
        }
        Sets::prepare();
        if (! Job::lock()) {
            throw new Refused('Another extension change is still running.');
        }
        try {
            if (($why = $this->blocker()) !== null) {
                throw new Refused($why);
            }
            if (Job::active($left = Job::read())) {
                if ($this->begun($left)) {
                    throw new Refused('The change before this one is still being finished. Try again in a minute.'); // recover() does that, and only that
                }
                $this->undo($left, 'It was left unfinished.'); // nothing of it was live yet
            }
            $job = $plan();
            foreach ([Job::crashFile(true), Sets::root().'/before.json', Job::dir().'/structure.json', Job::opened()] as $file) {
                @unlink($file);
            }
            $token = Str::random(48);
            Job::save($job + ['kind' => $kind, 'what' => $what, 'token' => hash('sha256', $token), 'set' => bin2hex(random_bytes(8)), 'from' => Sets::current(), 'enabled_before' => $this->manager->enabledIds(),
                'attempts' => [], 'packages' => [], 'fetched' => [], 'started_at' => time(), 'by' => auth()->id()]);

            return $token;
        } finally {
            Job::unlock();
        }
    }

    /** The page that was doing it is gone: whoever opens this one goes on. Not while a step is at work or was a moment ago. */
    public function carryOn(): ?string
    {
        if (! Job::lock()) {
            return null;
        }
        try {
            $job = Job::read();
            if (! Job::active($job) || Job::idle() < 5) {
                return null;
            }
            $token = Str::random(48);
            Job::save(['token' => hash('sha256', $token)] + $job);

            return $token;
        } finally {
            Job::unlock();
        }
    }

    /**
     * The next step. Ask again until the phase is done or failed. Safe to call twice at once, or again after no answer came.
     *
     * @return array<string, mixed>
     */
    public function next(): array
    {
        if (Job::forCron($job = Job::read())) {
            return ['waits' => true] + $this->report($job); // before the lock: the cron job may be reaching for it
        }
        if (! Job::lock()) {
            return ['busy' => true] + $this->report(Job::read());
        }
        try {
            $job = Job::read();

            return $this->report(Job::active($job) ? $this->step($job) : $job);
        } finally {
            Job::unlock();
        }
    }

    /**
     * @param  array<string, mixed>  $job
     * @return array<string, mixed>
     */
    private function step(array $job): array
    {
        TimeLimit::raise(600);
        if (function_exists('ignore_user_abort')) {
            ignore_user_abort(true);
        }
        $phase = (string) $job['phase'];
        if (is_file(Job::crashFile(true))) {
            $crash = Disk::read(Job::crashFile(true));

            return $this->fails($job, $this->nameOf((string) ($crash['id'] ?? '')).' stopped with an error while it was starting.', (string) ($crash['why'] ?? ''));
        }
        if ($job['passed'] ?? false) {
            return $this->close($job);
        }
        $tries = $job['attempts'][$phase] = (int) ($job['attempts'][$phase] ?? 0) + ($phase === 'fetch' ? 0 : 1);
        $job['at'][$phase] ??= time();
        try {
            Job::save($job);
        } catch (RuntimeException $e) {
            return $phase === 'undo' ? $this->undo($job, (string) ($job['message'] ?? ''), $e->getMessage()) : $this->fails($job, $this->reason($e), $e->getMessage());
        }
        if ($phase === 'undo') {
            return $this->undo($job, (string) ($job['message'] ?? ''), (string) ($job['detail'] ?? ''));
        }
        if (($phase === 'apply' && $tries > 1) || $tries > 2) {
            $stopped = (string) ($job['stopped'] ?? '');

            return $this->fails($job, str_contains($stopped, 'Maximum execution time') ? 'Your server stops every page after '.(int) ini_get('max_execution_time').' seconds, and this takes longer on a site of your size. Ask your host to raise PHP’s max_execution_time to 300.'
                : 'The server stopped this step before it was done.', $stopped);
        }
        register_shutdown_function(function (): void {
            $e = error_get_last();
            if ($e !== null && in_array($e['type'], [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR], true) && Job::active()) {
                Job::save(['stopped' => $e['message']] + Job::read());
            }
        });
        try {
            $job = match ($phase) {
                'resolve' => ['packages' => $this->packages($job), 'phase' => 'fetch'] + $job,
                'fetch' => $this->fetch($job),
                'autoload' => $this->autoload($job),
                'try' => $this->try($job),
                'apply' => $this->apply($job),
                default => $this->check($job),
            };
            if ($job['phase'] !== 'done') {
                Job::save($job);
            }
        } catch (Throwable $e) {
            if (! $e instanceof Refused) {
                Disk::log($e);
            }
            if ($phase === 'check' && ! $this->databaseAnswers()) {
                $job['attempts']['check'] = 0; // says nothing about the change: look again when it's back
                Job::save($job);

                return $job;
            }
            $job = $this->fails(Job::read() ?: $job, $this->reason($e), $e instanceof Refused ? mb_substr($e->detail, 0, 4000) : get_class($e));
        }

        return $job;
    }

    /**
     * @param  array<string, mixed>  $job
     * @return list<array<string, mixed>>
     */
    private function packages(array $job): array
    {
        return $job['kind'] === 'remove' && $job['from'] !== null
            ? $this->builder->without($job['set'], $job['require'], $job['from'])
            : $this->builder->resolve($job['set'], $job['require'], $job['only'], $job['lock'] ?? ($job['from'] ? Sets::path($job['from']).'/composer.lock' : null));
    }

    /**
     * A change that lost its browser once it had begun for real: the next visitor, or the scheduler, finishes its check, or
     * its undo. Before that it only waits, harming nobody, for its browser to come back.
     */
    public function recover(): void
    {
        $job = Job::read();
        if (! Job::active($job)) {
            @unlink(Job::marker());

            return;
        }
        $console = $this->app->runningInConsole();
        if ($console) {
            @touch(Job::cron());
        }
        $mine = Job::forCron($job);
        if ($mine ? ! $console : (Job::idle() < self::GONE_AFTER || ! $this->begun($job))) {
            return;
        }
        if (! Job::lock()) {
            return;
        }
        try {
            $job = Job::read();
            if (Job::active($job) && ($mine || Job::idle() >= self::GONE_AFTER) && ! $this->startedBefore($job)) {
                $this->step($job);
            }
        } finally {
            Job::unlock();
        }
    }

    /**
     * Whether anything live may have changed already.
     *
     * @param  array<string, mixed>  $job
     */
    private function begun(array $job): bool
    {
        return in_array($job['phase'], ['check', 'undo'], true) || isset($job['attempts']['apply']);
    }

    /**
     * Whether this PHP started before the change went live (a long command, or safe mode): it can't tell if it works.
     *
     * @param  array<string, mixed>  $job
     */
    private function startedBefore(array $job): bool
    {
        if ($job['phase'] !== 'check' || ($job['passed'] ?? false) || Sets::current() !== $job['set']) {
            return false;
        }

        return array_diff(array_intersect($job['enable'], $this->manager->enabledIds()), array_keys($this->manager->running() + $this->manager->failures())) !== [];
    }

    /** Whether visitors could use the site since the database was changed. */
    private function wasOpen(): bool
    {
        return is_file(Job::opened()) || ! $this->app->isDownForMaintenance();
    }

    /**
     * @param  array<string, mixed>  $job
     * @return array<string, mixed>
     */
    private function fails(array $job, string $why, string $detail = ''): array
    {
        $live = ($job['migrating'] ?? false) && $job['phase'] === 'check' && Sets::current() === $job['set'] && $this->wasOpen();

        return $live ? $this->turnOffInstead($job, $why, $detail) : $this->undo($job, $why, $detail);
    }

    /**
     * It doesn't work, but members may have written in its tables: off, and nothing is taken away.
     *
     * @param  array<string, mixed>  $job
     * @return array<string, mixed>
     */
    private function turnOffInstead(array $job, string $why, string $detail): array
    {
        @unlink(Job::crashFile(true));
        $was = $job['from'] === null || $job['from'] === $job['set'] ? [] : Sets::extensions($job['from']);
        $now = Sets::extensions((string) $job['set']);
        // Whoever didn't start; else whoever is new or another version; else everything that was installed.
        $off = array_values(array_diff($job['enable'], array_keys($this->manager->running())))
            ?: array_values(array_filter($job['enable'], fn ($id) => ! in_array($id, $job['enabled_before'], true) || (isset($now[$id]) && $job['from'] !== $job['set'] && $now[$id]['version'] !== ($was[$id]['version'] ?? null))))
            ?: array_values(array_intersect($job['enable'], array_keys($now)));
        $this->settings->flush();
        $this->settings->set(ExtensionManager::ENABLED_KEY, array_values(array_diff($job['enable'], $off)));
        $this->settings->set(ExtensionManager::FAILED_KEY, array_fill_keys($off, mb_substr($detail ?: $why, 0, 500)) + $this->manager->failures());
        $this->settled($job);

        return $this->finished(['phase' => 'failed', 'message' => $why, 'detail' => $detail,
            'note' => 'The site was open already, so nothing was taken back: '.implode(', ', array_map($this->nameOf(...), $off)).' is turned off, and what members wrote is kept.'] + $job);
    }

    /**
     * @param  array<string, mixed>  $job
     * @return array<string, mixed>
     */
    private function fetch(array $job): array
    {
        $job['fetched'] = $this->builder->fetch($job['set'], $job['packages'], $job['fetched'], $job['from']);

        return ['phase' => count($job['fetched']) === count($job['packages']) ? 'autoload' : 'fetch'] + $job;
    }

    /**
     * @param  array<string, mixed>  $job
     * @return array<string, mixed>
     */
    private function autoload(array $job): array
    {
        $this->builder->autoload($job['set'], $job['packages']);

        return ['phase' => 'try'] + $job;
    }

    /**
     * @param  array<string, mixed>  $job
     * @return array<string, mixed>
     */
    private function try(array $job): array
    {
        $this->allRunning($job);
        if ($this->pending($job) === []) {
            $this->homeAnswers(); // with database changes to come, that's for the check
        }

        return ['phase' => 'apply'] + $job;
    }

    /**
     * @param  array<string, mixed>  $job
     * @return array<string, mixed>
     */
    private function apply(array $job): array
    {
        $this->allRunning($job);
        $pending = $this->pending($job);
        $erase = is_string($job['erase'] ?? null) ? ($this->data()[$job['erase']] ?? ($this->told($job['erase'])->exists() || $this->settingsOf($job['erase']) !== [] ? ['tables' => [], 'columns' => [], 'migrations' => []] : null)) : null;
        Sets::rememberPointer();
        if ($pending !== [] || $erase !== null) {
            $job['down'] = ! $this->app->isDownForMaintenance(); // the owner's own maintenance stays theirs to end
            Job::save($job);
            if ($job['down']) {
                Artisan::call('down', ['--retry' => 15]);
            }
            $job['backup'] = $this->backups->create('before-extension', false);
            $shape = Structure::read();
            Disk::put(Job::dir().'/structure.json', $shape);
            $job['last_migration'] = (int) DB::table('migrations')->max('id');
            $job['data'] = $this->data();
            $job['migrating'] = true;
            Job::save($job);
            foreach ($pending as $id => $files) {
                $shape = $this->migrate($id, $files, $shape);
            }
            if ($erase !== null) {
                Structure::drop(['tables' => $erase['tables'], 'columns' => $erase['columns']], $shape);
                DB::table('migrations')->whereIn('migration', $erase['migrations'])->delete();
                $this->told($job['erase'])->delete();
                array_map($this->settings->forget(...), $this->settingsOf($job['erase']));
                $this->settings->set(self::DATA_KEY, array_diff_key($this->data(), [$job['erase'] => 1]));
                Remembered::wake($job['erase']);
            }
            $this->backups->keepExtensionMigrations();
        }
        $job['routes'] = $this->forgetRoutes(); // a cached list of addresses would miss the new ones
        $job['phase'] = 'check';
        Job::save($job); // before the pointer: from then on it may be live, and only a check may decide about it
        Sets::pointTo($job['set'], $job['set'] === $job['from'] ? Sets::previous() : ($erase === null ? $job['from'] : null));
        $this->settings->set(ExtensionManager::ENABLED_KEY, array_values(array_unique($job['enable'])));
        $this->settings->set(ExtensionManager::FAILED_KEY, array_diff_key($this->manager->failures(), array_flip($job['enable'])));

        return $job;
    }

    /**
     * What the owner set for an extension: "<its id>.…". An id without a dash is a folder's (Composer's come from "maker/name"),
     * and could be a word that begins Forumwright's own settings, like "site".
     *
     * @return list<string>
     */
    private function settingsOf(string $id): array
    {
        return str_contains($id, '-') ? $this->settings->under($id.'.') : [];
    }

    /** The notifications an extension told members (Notifications\Tell). */
    private function told(string $id): Rows
    {
        return DB::table('member_notifications')->where('kind', 'like', addcslashes($id, '\\%_').'.%');
    }

    /**
     * @param  array<string, mixed>  $job
     * @return array<string, mixed>
     */
    private function check(array $job): array
    {
        if (Sets::current() !== $job['set']) {
            throw new Refused('The server stopped this step before it was done.'); // just before it went live
        }
        $this->allRunning($job);
        $this->homeAnswers();
        $this->remember($job);
        $job = ['migrating' => false, 'passed' => true] + $job; // it worked: from here on it's only ever finished, never taken back
        Job::save($job);

        return $this->close($job);
    }

    /**
     * @param  array<string, mixed>  $job
     * @return array<string, mixed>
     */
    private function close(array $job): array
    {
        $this->settled($job);
        if ($job['kind'] === 'rebuild') {
            Disk::remove(Backups::extensionsFolder(), Job::dir());
        }

        return $this->finished(['phase' => 'done'] + $job);
    }

    /**
     * The new set stays.
     *
     * @param  array<string, mixed>  $job
     * @return array<string, mixed>
     */
    private function finished(array $job): array
    {
        @unlink(Sets::root().'/before.json');
        @unlink(Job::dir().'/structure.json');
        Sets::tidy([Sets::current(), Sets::previous()]);
        $this->backups->prune(nightly: PHP_INT_MAX, updates: PHP_INT_MAX);
        $job = $this->end(['migrating' => false, 'finished_at' => time()] + $job);
        $this->note($job);
        if ($job['routes'] ?? false) {
            $this->cacheRoutes();
        }

        return $job;
    }

    /**
     * The last word on a job. Where even that can't be written, the job goes: nothing is left to do for it.
     *
     * @param  array<string, mixed>  $job
     * @return array<string, mixed>
     */
    private function end(array $job): array
    {
        try {
            Job::save($job);
        } catch (RuntimeException $e) {
            Disk::log($e);
            @unlink(Job::dir().'/job.json');
        }
        @unlink(Job::opened());

        return $job;
    }

    private function reason(Throwable $e): string
    {
        $free = $e instanceof Refused ? null : Disk::free();

        return $free !== null && $free < 1_000_000 ? 'The server’s disk is full.' : mb_substr($e->getMessage(), 0, 500);
    }

    /**
     * Everything as it was: the pointer, the database, what was on. Can be cut off and called again.
     *
     * @param  array<string, mixed>  $job
     * @return array<string, mixed>
     */
    private function undo(array $job, string $why, string $detail = ''): array
    {
        $job = ['phase' => 'undo', 'message' => $why, 'detail' => $detail] + $job;
        Sets::pointBack(); // first: from here on, every visitor has the old set again
        try {
            Job::save($job);
        } catch (RuntimeException $e) {
            Disk::log($e); // a full disk: the rest still has to happen, and the new set's files are about to go
        }
        @unlink(Job::crashFile(true));
        if (($job['set'] ?? null) !== ($job['from'] ?? null) && ! in_array($job['set'] ?? null, [Sets::current(), Sets::previous()], true)) {
            Disk::remove(Sets::path((string) $job['set']), Sets::root());
        }
        try {
            if ($job['migrating'] ?? false) {
                $this->undoDatabase($job);
            }
            $this->settings->flush();
            $this->settings->set(ExtensionManager::ENABLED_KEY, $job['enabled_before']);
        } catch (Throwable $e) {
            Disk::log($e);
            if (! $this->databaseAnswers()) {
                $job['attempts']['undo'] = 0; // no database at all isn't a failed try: go on when it's back
                rescue(fn () => Job::save($job), report: false);

                return $job;
            }
            if ((int) ($job['attempts']['undo'] ?? 0) < 2) {
                return $job; // asked again, it starts over
            }
            $job['by_hand'] = $job['backup'] ?? null; // the screen names the backup to restore
        }
        $job['migrating'] = false; // before the site opens again: from then on, nothing may touch the database twice
        $this->end($job);
        $this->settled($job);
        $job = ['phase' => 'failed', 'finished_at' => time()] + $job;
        if (is_file(Job::dir().'/job.json')) {
            $this->end($job);
        }
        $this->note($job);
        @unlink(Job::dir().'/structure.json');
        if ($job['routes'] ?? false) {
            $this->cacheRoutes();
        }

        return $job;
    }

    /** @param array<string, mixed> $job  what it notes there stays, also when it stops half-way */
    private function undoDatabase(array &$job): void
    {
        /** @var array<string, array{columns: array<string, string>, indexes: array<string, string>, foreign: array<string, string>}> $before */
        $before = Disk::read(Job::dir().'/structure.json');
        $open = $this->wasOpen(); // somebody ended maintenance by hand, while the old set was still the live one
        // A restore that was cut off leaves the right tables with nothing in them: once begun (its own mark says so), it's always done in full.
        if (Backups::unfinished() === null && $before !== [] && Structure::undo($before)) {
            DB::table('migrations')->where('id', '>', (int) $job['last_migration'])->delete();
            if ($open) {
                $job['note'] = 'Someone opened the site while this was running, so rows that this change rewrote were left as they are, to keep what members wrote. The backup from before it is '.$job['backup'].'.';
            } else {
                $this->backups->restoreChanged((string) $job['backup']); // a migration can change any row, by any road: compare them all
            }
            $this->settings->flush();
            $this->settings->set(self::DATA_KEY, $job['data']);

            return;
        }
        // Something that was there before was changed or removed.
        if ($open && ! isset($job['note'])) {
            $job['note'] = 'Someone opened the site while this was running. What was written meanwhile is in the backup '.$this->backups->create('before-restore', false).'.';
        }
        Job::save($job);
        $this->backups->restore((string) $job['backup'], safetyBackup: false, catchUp: false, strangers: Backups::LEAVE); // the tables of then, for the code of then; another program's are left as they are
    }

    private function databaseAnswers(): bool
    {
        try {
            DB::reconnect();
            DB::select('select 1');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /** @param array<string, mixed> $job */
    private function settled(array $job): void
    {
        if ($job['down'] ?? false) {
            Artisan::call('up');
        }
        $this->restartWorkers();
    }

    /** @return bool whether there was a cached list of addresses */
    private function forgetRoutes(): bool
    {
        $there = is_file($this->app->getCachedRoutesPath());
        Artisan::call('route:clear');
        @touch(ExtensionManager::changed());

        return $there;
    }

    /**
     * PHP may keep a file's code in memory after the file changed, and on many servers (ours too) it never looks again. Whether
     * it will use the new one: we told it to, or it looks by itself.
     */
    private function readAgain(string $file): bool
    {
        if (! filter_var(ini_get('opcache.enable'), FILTER_VALIDATE_BOOL)) {
            return true;
        }

        return (function_exists('opcache_invalidate') && @opcache_invalidate($file, true)) || (filter_var(ini_get('opcache.validate_timestamps'), FILTER_VALIDATE_BOOL) && (int) ini_get('opcache.revalidate_freq') <= 2);
    }

    /**
     * As it was before, for hosts that cache it when they start (our Docker images). After the answer is sent: the command
     * starts a second Forumwright in this PHP. When it doesn't work the site only loses a little speed.
     */
    private function cacheRoutes(): void
    {
        $this->app->terminating(function (): void {
            try {
                Artisan::call('route:cache');
                if (! $this->readAgain($this->app->getCachedRoutesPath())) {
                    @unlink($this->app->getCachedRoutesPath()); // no list is slower, an old one is wrong
                }
            } catch (Throwable $e) {
                Disk::log($e);
            } finally {
                Container::setInstance($this->app);
                Facade::setFacadeApplication($this->app);
                Facade::clearResolvedInstances();
            }
        });
    }

    /** Workers keep code and extensions in memory from the moment they start. */
    private function restartWorkers(): void
    {
        try {
            Artisan::call('queue:restart');
            Cache::forever('laravel:reverb:restart', now()->getTimestamp()); // what reverb:restart does; a web request hasn't got that command
        } catch (Throwable $e) {
            Disk::log($e);
        }
    }

    /** @param array<string, mixed> $job */
    private function allRunning(array $job): void
    {
        foreach ($job['enable'] as $id) {
            if (! isset($this->manager->running()[$id])) {
                $why = $this->manager->failures()[$id] ?? 'It didn’t start.';

                throw new Refused($this->nameOf($id).' doesn’t work here.', $why);
            }
        }
    }

    /** The home page as a guest, in this very request. */
    private function homeAnswers(): void
    {
        $mine = $this->app->make('request');
        PreventRequestsDuringMaintenance::except([Job::PATH, '/']);
        try {
            $response = $this->app->make(Kernel::class)->handle(Request::create(url('/')));
        } finally {
            $this->app->instance('request', $mine);
        }
        if ($response->getStatusCode() >= 500) {
            $e = $response->exception ?? null;

            throw new Refused('The home page stopped working with this change.', $e instanceof Throwable ? get_class($e).': '.$e->getMessage() : 'Status '.$response->getStatusCode());
        }
    }

    /**
     * Migrations that haven't run yet, of every extension that will be on.
     *
     * @param  array<string, mixed>  $job
     * @return array<string, list<string>> id => files
     */
    private function pending(array $job): array
    {
        $ran = array_flip(DB::table('migrations')->pluck('migration')->all());
        $data = $this->data();
        $out = [];
        $seen = [];
        foreach ($job['enable'] as $id) {
            foreach (glob($this->manager->all()[$id]->path('database/migrations/*.php')) ?: [] as $file) {
                $name = basename($file, '.php');
                $mine = in_array($name, (array) ($data[$id]['migrations'] ?? []), true);
                if (isset($seen[$name]) || (isset($ran[$name]) && ! $mine && $this->manager->all()[$id]->source === 'installed')) {
                    throw new Refused($this->nameOf($id).' has a database file with a name that is taken already ('.$name.'), so its tables can’t be made.');
                }
                $seen[$name] = true;
                if (! isset($ran[$name])) {
                    $out[$id][] = $file;
                }
            }
        }

        return $out;
    }

    /**
     * @param  list<string>  $files
     * @param  array<string, array{columns: array<string, string>, indexes: array<string, string>, foreign: array<string, string>}>  $before
     * @return array<string, array{columns: array<string, string>, indexes: array<string, string>, foreign: array<string, string>}> the tables' shape now
     */
    private function migrate(string $id, array $files, array $before): array
    {
        foreach ($files as $file) {
            Artisan::call('migrate', ['--force' => true, '--path' => $file, '--realpath' => true]);
        }
        $now = Structure::read();
        $added = Structure::added($before, $now);
        $data = $this->data();
        $mine = $data[$id] ?? ['package' => $this->manager->all()[$id]->name, 'tables' => [], 'columns' => [], 'migrations' => []];
        $data[$id] = [
            'tables' => array_values(array_unique([...$mine['tables'], ...$added['tables']])),
            'columns' => array_merge_recursive($mine['columns'], array_diff_key($added['columns'], array_flip($mine['tables']))),
            'migrations' => [...$mine['migrations'], ...array_map(fn (string $f) => basename($f, '.php'), $files)],
        ] + $mine;
        $this->settings->set(self::DATA_KEY, $data);

        return $now;
    }

    /**
     * What each extension that's on says about members' data, for when it's off or gone.
     *
     * @param  array<string, mixed>  $job
     */
    private function remember(array $job): void
    {
        $data = $before = $this->data();
        foreach ($job['enable'] as $id) {
            $extension = $this->manager->running()[$id];
            Remembered::wake($id);
            $said = Remembered::of($extension);
            if ($said !== null) {
                $data[$id] = ['personal' => $said, 'name' => $extension->name] + ($data[$id] ?? ['package' => $extension->name, 'tables' => [], 'columns' => [], 'migrations' => []]);
            } elseif (isset($data[$id])) {
                unset($data[$id]['personal']);
            }
        }
        if ($data !== $before) {
            $this->settings->set(self::DATA_KEY, $data);
        }
    }

    /** @return array<string, array{package: string, name?: string, folders?: list<string>, personal?: array<string, mixed>, tables: list<string>, columns: array<string, list<string>>, migrations: list<string>}> */
    public function data(): array
    {
        $data = $this->settings->get(self::DATA_KEY, []);

        return is_array($data) ? $data : [];
    }

    /** @return array<string, string> */
    private function required(): array
    {
        $set = Sets::current();

        return $set === null ? [] : (array) (Disk::read(Sets::path($set).'/composer.json')['require'] ?? []);
    }

    /** @return list<string> what's on and here */
    private function on(): array
    {
        return array_values(array_intersect($this->manager->enabledIds(), array_keys($this->manager->all())));
    }

    private function nameOf(string $id): string
    {
        return ($this->manager->all()[$id] ?? null)?->name ?: ($id === '' || $id === 'set' ? 'An extension' : $id);
    }

    /**
     * One line in the log of who did what: "Lately" on the screen reads it too.
     *
     * @param  array<string, mixed>  $job
     */
    private function note(array $job): void
    {
        try {
            Watch::forget();
            $was = array_column($job['from'] === null ? [] : Sets::extensions($job['from']), null, 'package');
            $now = array_column($job['packages'] ?? [], null, 'name');
            $changed = [];
            foreach ($job['what'] !== [] ? $job['what'] : array_keys($now) as $name) {
                $changed[] = array_filter(['name' => $was[$name]['name'] ?? $now[$name]['extra']['forumwright']['name'] ?? $this->nameOf(Sets::idFor($name)), 'from' => $was[$name]['version'] ?? null, 'to' => ltrim((string) ($now[$name]['version'] ?? ''), 'v')]);
            }
            $changed = array_values(array_filter($changed, fn ($c) => $job['what'] !== [] || (isset($c['from'], $c['to']) && $c['from'] !== $c['to'])));
            $this->log->record(User::query()->find($job['by'] ?? null), 'extension.'.($job['phase'] === 'done' ? $job['kind'] : 'put-back'), details: ['changed' => array_slice($changed, 0, 20)] + ($job['phase'] === 'done' ? [] : ['kind' => $job['kind'], 'message' => mb_substr((string) $job['message'], 0, 300)]));
        } catch (Throwable $e) {
            Disk::log($e); // the change itself is over, and right
        }
    }

    /**
     * What the browser may know.
     *
     * @param  array<string, mixed>  $job
     * @return array<string, mixed>
     */
    private function report(array $job): array
    {
        $names = array_filter(array_map(fn ($p) => $p['extra']['forumwright']['name'] ?? null, array_column($job['packages'] ?? [], null, 'name')), 'is_string');

        return [
            'phase' => $job['phase'] ?? 'none', 'kind' => $job['kind'] ?? null, 'what' => $job['what'] ?? [], 'names' => array_map(fn (string $p) => $names[$p] ?? $this->nameOf(Sets::idFor($p)), $job['what'] ?? []), 'message' => $job['message'] ?? null, 'detail' => $job['detail'] ?? null,
            'packages' => array_map(fn ($p) => $p['name'].' '.$p['version'], $job['packages'] ?? []), 'fetched' => count($job['fetched'] ?? []), 'by_hand' => $job['by_hand'] ?? null, 'note' => $job['note'] ?? null,
        ];
    }
}
