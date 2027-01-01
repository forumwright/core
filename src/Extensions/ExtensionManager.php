<?php

namespace Forumwright\Extensions;

use Composer\Semver\Semver;
use Forumwright\Errors\ErrorPage;
use Forumwright\Forumwright;
use Forumwright\Settings\Settings;
use Forumwright\View\Kit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use PDOException;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Finds extensions, decides which run, and runs each one ISOLATED: a throw in extend.php, register() or
 * boot() switches that extension off, records why (Admin → Extensions shows it) and lets the site go on.
 * Wrapping only hook callbacks would let one extension take the whole site down.
 *
 * Discovery is cached in bootstrap/cache/forumwright-extensions.php, rebuilt when extensions/ or
 * vendor/composer/installed.json change, so a request never parses installed.json.
 */
final class ExtensionManager
{
    public const ENABLED_KEY = 'extensions.enabled';

    public const FAILED_KEY = 'extensions.failed';

    /** @var array<string, Extension>|null */
    private ?array $all = null;

    /** @var array<string, Extension> */
    private array $running = [];

    /** @var array<string, string> id => reason, this request */
    private array $failures = [];

    private bool $safeMode = false;

    /** This request alone starts the set of a change that isn't live yet. */
    private bool $trying = false;

    /** Who is starting right now: named when PHP ends without a word. */
    private ?string $starting = null;

    public function __construct(
        private readonly Application $app,
        private readonly Settings $settings,
        private readonly LoggerInterface $log,
        private readonly string $extensionsPath,
        private readonly string $installedJson,
        private readonly string $cacheFile,
    ) {}

    public function enterSafeMode(): void
    {
        $this->safeMode = true;
    }

    public function inSafeMode(): bool
    {
        return $this->safeMode;
    }

    /**
     * Every extension found, enabled or not.
     *
     * @return array<string, Extension>
     */
    public function all(): array
    {
        return $this->all ??= $this->discover();
    }

    /** @return array<string, Extension> */
    public function running(): array
    {
        return $this->running;
    }

    /** @return list<string> */
    public function enabledIds(): array
    {
        $ids = $this->settings->get(self::ENABLED_KEY, []);

        return is_array($ids) ? array_values(array_filter($ids, 'is_string')) : [];
    }

    /**
     * Reasons extensions were switched off, kept until the admin enables them again.
     *
     * @return array<string, string>
     */
    public function failures(): array
    {
        $stored = $this->settings->get(self::FAILED_KEY, []);

        return (is_array($stored) ? $stored : []) + $this->failures;
    }

    public function enable(string $id): void
    {
        $ext = $this->all()[$id] ?? throw new \InvalidArgumentException("No extension named {$id}.");
        if (($why = $this->incompatibility($ext)) !== null) {
            throw new RuntimeException($why);
        }
        $ids = array_values(array_unique([...$this->enabledIds(), $id]));
        $this->settings->set(self::ENABLED_KEY, $ids);
        $failed = $this->failures();
        unset($failed[$id]);
        $this->settings->set(self::FAILED_KEY, $failed);
    }

    public function disable(string $id): void
    {
        $this->settings->set(self::ENABLED_KEY, array_values(array_diff($this->enabledIds(), [$id])));
    }

    /** Touched at every change of what runs. */
    public static function changed(): string
    {
        return storage_path('framework/extensions-changed');
    }

    /** A request that builds or undoes a change starts none; one that tries a change starts that change's set. */
    public function prepareFor(?Request $request): void
    {
        $mode = $request === null ? null : Job::mode($request);
        if ($mode === 'none') {
            $this->safeMode = true;
        }
        // Another container can have its own list of addresses, from before the last change: it goes on without one.
        if ($this->app->routesAreCached() && (int) @filemtime(self::changed()) > (int) @filemtime($this->app->getCachedRoutesPath())) {
            @unlink($this->app->getCachedRoutesPath());
            $this->app->instance('routes.cached', false);
        }
        if ($mode === 'try') {
            $this->trying = true;
            $this->safeMode = (bool) config('forumwright.safe_mode');
            $this->app->instance('routes.cached', false); // the cached list of addresses is the old set's
        }
    }

    /** Phase 1, from the core provider's register(): autoload + register() of each enabled extension. */
    public function registerAll(): void
    {
        if ($this->safeMode) {
            return;
        }
        $this->turnOffCrashed();
        $all = $this->all();
        $ids = $this->trying ? (array) Job::read()['enable'] : $this->enabledIds();
        if (array_intersect_key($all, array_flip($ids)) === []) {
            return;
        }
        $this->watch();
        $set = $this->set();
        if ($set !== null && array_filter($ids, fn ($id) => ($all[$id] ?? null)?->source === 'installed') !== []) {
            $this->starting = 'set';
            try {
                require_once Sets::path($set).'/vendor/autoload.php';
            } catch (Throwable $e) {
                $this->log->error('The installed extensions couldn’t be loaded: '.$e->getMessage(), ['exception' => $e]);
                $all = array_filter($all, fn (Extension $x) => $x->source !== 'installed');
            }
        }
        // Everybody's classes first: one that offers something to others is asked for with class_exists() in their extend.php, whoever
        // was turned on first.
        $ready = [];
        foreach ($ids as $id) {
            $ext = $all[$id] ?? null;
            if ($ext === null) {
                continue; // enabled, then removed from disk: nothing to run
            }
            if (($why = $this->incompatibility($ext)) !== null) {
                $this->fail($ext, $why, null);

                continue;
            }
            $this->autoload($ext);
            $ready[$id] = $ext;
        }
        foreach ($ready as $id => $ext) {
            $this->starting = $id;
            $this->isolated($ext, function () use ($ext) {
                foreach ($ext->extenders() as $extender) {
                    $extender->register($this->app, $ext);
                }
                if (! $this->app->isBooted()) { // later on, our own parts are there too
                    Kit::keepPrefix($this->app);
                }
                $this->running[$ext->id] = $ext;
            });
        }
        $this->starting = null;
    }

    private function set(): ?string
    {
        return $this->trying ? (is_string($id = Job::read()['set'] ?? null) ? $id : null) : Sets::current();
    }

    /** Some errors can't be caught (a class that doesn't fit its parent): the next request reads who it was. */
    private function watch(): void
    {
        register_shutdown_function(function (): void {
            $e = error_get_last();
            if ($this->starting === null || $e === null || ! in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
                return;
            }
            // Out of memory or time says nothing about who was starting just then, except when only this change is new.
            if (! $this->trying && preg_match('/^(Allowed memory size|Maximum execution time)/', $e['message'])) {
                return;
            }
            Disk::put(Job::crashFile($this->trying), ['id' => $this->starting, 'why' => $e['message']]);
        });
    }

    private function turnOffCrashed(): void
    {
        if ($this->trying || ! is_file(Job::crashFile(false))) {
            return;
        }
        $crash = Disk::read(Job::crashFile(false));
        @unlink(Job::crashFile(false));
        foreach ($this->all() as $id => $ext) {
            if (in_array($id, $this->enabledIds(), true) && ($id === ($crash['id'] ?? null) || (($crash['id'] ?? null) === 'set' && $ext->source === 'installed'))) {
                $this->fail($ext, (string) ($crash['why'] ?? 'It stopped the whole page.'), null);
            }
        }
    }

    /**
     * The extension this error came out of: the one whose code stood nearest to it.
     */
    public function culprit(Throwable $e): ?Extension
    {
        $places = [];
        $on = $this->trying ? (array) (Job::read()['enable'] ?? []) : $this->enabledIds();
        foreach ($this->all() as $ext) {
            if (in_array($ext->id, $on, true)) {
                $places[(realpath($ext->path) ?: $ext->path).DIRECTORY_SEPARATOR] = $ext;
            }
        }
        $chain = [];
        for (; $e !== null; $e = $e->getPrevious()) {
            array_unshift($chain, $e); // the first one is where it began
        }
        foreach ($places === [] ? [] : $chain as $one) {
            foreach ([$one->getFile(), ...array_column($one->getTrace(), 'file')] as $file) {
                foreach ($places as $place => $ext) {
                    if (str_starts_with(self::written($file), $place)) {
                        return $ext;
                    }
                }
            }
        }

        return null;
    }

    /** A view runs as a file of its own, which says at its end where it was written. */
    private static function written(string $file): string
    {
        $compiled = (string) config('view.compiled');
        if ($compiled === '' || ! str_starts_with($file, $compiled) || ! is_file($file)) {
            return realpath($file) ?: $file;
        }

        return preg_match('~/\*\*PATH (.*) ENDPATH\*\*/~', (string) file_get_contents($file, offset: max(0, (int) filesize($file) - 2000)), $at) ? (realpath($at[1]) ?: $at[1]) : $file;
    }

    /**
     * What an extension registers with Laravel itself (a service provider of its own) starts after isolated() has let go of
     * it. Broken there, every page would be broken, the admin too: so it's noted down, and the next request goes without it.
     */
    public static function brokeTheStart(Throwable $e): void
    {
        try {
            $app = app();
            if ($app->isBooted() || ! $app->bound(self::class)) {
                return;
            }
            for ($one = $e; $one !== null; $one = $one->getPrevious()) {
                if ($one instanceof PDOException) {
                    return; // the database is away: that's nobody's fault here
                }
            }
            $manager = $app->make(self::class);
            if (($ext = $manager->culprit($e)) !== null) {
                Disk::put(Job::crashFile($manager->trying), ['id' => $ext->id, 'why' => mb_substr($e::class.': '.$e->getMessage(), 0, 300).self::asked()]);
            }
        } catch (Throwable) {
            // the page about the error comes first
        }
    }

    /**
     * The address it happened at: an extension that reads the request while it starts can break at a single one. Without the
     * values behind the "?", and without long codes: a link to a new password has one.
     */
    private static function asked(): string
    {
        if (app()->runningInConsole() || ! app()->bound('request')) {
            return '';
        }
        $request = app('request');
        $names = implode('&', array_slice(array_keys($request->query()), 0, 10));

        return ' (at '.$request->method().' /'.mb_substr((string) preg_replace(ErrorPage::CODE, '…', $request->path() === '/' ? '' : $request->path()).($names === '' ? '' : '?'.$names), 0, 150).')';
    }

    /** Phase 2, from the core provider's boot(). */
    public function bootAll(): void
    {
        foreach ($this->running as $ext) {
            $this->starting = $ext->id;
            $this->isolated($ext, function () use ($ext) {
                foreach ($ext->extenders() as $extender) {
                    $extender->boot($this->app, $ext);
                }
            });
        }
        $this->starting = null;
    }

    /** Why this extension can't run on this core, or null when it can. */
    public function incompatibility(Extension $ext): ?string
    {
        if ($ext->requires === '') {
            return $ext->source === 'folder' ? 'extension.json has no "requires": { "forumwright": "…" } constraint.'
                : 'composer.json has no "require": { "forumwright/core": "…" }.';
        }
        try {
            if (! Semver::satisfies(Forumwright::version(), $ext->requires)) {
                return 'Needs '.Needs::words('Forumwright', $ext->requires, Forumwright::version()).'; this site runs '.Forumwright::version().'.';
            }
        } catch (\UnexpectedValueException) {
            return ($ext->source === 'folder' ? '"requires.forumwright" in extension.json' : '"forumwright/core" in composer.json')." is not a valid version constraint: {$ext->requires}";
        }

        return null;
    }

    /** Whether what an extension asks for allows this Forumwright. A test version counts as the version it leads to. */
    public static function fits(string $needs, string $forumwright): bool
    {
        try {
            return $needs !== '' && Semver::satisfies((string) preg_replace('/-.*$/', '', $forumwright), $needs);
        } catch (\UnexpectedValueException) {
            return false;
        }
    }

    /** Is that reason a sentence for the owner? Errors have the name of their kind in front, or end without a full stop. */
    public static function plain(?string $reason): bool
    {
        return preg_match('/^(?!\S+: )[^\n]+[.!?。]$/uD', (string) $reason) === 1;
    }

    private function isolated(Extension $ext, \Closure $run): void
    {
        try {
            $run();
        } catch (Throwable $e) {
            // A plain RuntimeException is how an extension says in its own words what it needs: "The calendar needs …". The owner reads that.
            $this->fail($ext, ($e::class === RuntimeException::class && $e->getMessage() !== '' ? '' : $e::class.': ').$e->getMessage(), $e);
        }
    }

    private function fail(Extension $ext, string $reason, ?Throwable $e): void
    {
        unset($this->running[$ext->id]);
        $this->failures[$ext->id] = mb_substr($reason, 0, 500);
        $this->log->error("Forumwright switched off extension {$ext->id}: {$reason}", $e ? ['exception' => $e] : []);
        if ($this->trying) {
            return; // nobody else has it yet: the change is what fails, not the extension that's live
        }
        // Persist: it stays off (and the reason stays visible) until the admin enables it again.
        try {
            $this->settings->set(self::ENABLED_KEY, array_values(array_diff($this->enabledIds(), [$ext->id])));
            $this->settings->set(self::FAILED_KEY, [$ext->id => $this->failures[$ext->id]] + $this->failures());
        } catch (Throwable $persist) {
            $this->log->error('Could not record the extension failure: '.$persist->getMessage());
        }
    }

    /** Make every extension's classes findable, on or off, without running any of them. */
    public function autoloadAll(): void
    {
        foreach ($this->all() as $ext) {
            $this->autoload($ext);
        }
    }

    private function autoload(Extension $ext): void
    {
        foreach ($ext->autoload as $prefix => $dir) {
            spl_autoload_register(static function (string $class) use ($prefix, $dir) {
                if (! str_starts_with($class, $prefix)) {
                    return;
                }
                $file = $dir.'/'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
                if (is_file($file)) {
                    require $file;
                }
            });
        }
    }

    /** @return array<string, Extension> */
    private function discover(): array
    {
        $set = $this->set();
        // What the installed set holds is a file of its own in it, so it's never out of date.
        $installed = $set === null ? [] : $this->hydrate(Sets::extensions($set));

        return [...$this->found(), ...$installed];
    }

    /** @return array<string, Extension> */
    private function found(): array
    {
        $stamp = $this->stamp();
        if (is_file($this->cacheFile)) {
            $cached = require $this->cacheFile;
            if (is_array($cached) && ($cached['stamp'] ?? null) === $stamp && is_array($cached['extensions'] ?? null)) {
                return $this->hydrate($cached['extensions']);
            }
        }
        $found = [...$this->scanFolders(), ...$this->scanComposer()];
        ksort($found);
        $export = '<?php return '.var_export(['stamp' => $stamp, 'extensions' => $found], true).';'.PHP_EOL;
        $tmp = $this->cacheFile.'.'.bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $export) !== false) {
            @rename($tmp, $this->cacheFile);
            if (function_exists('opcache_invalidate')) {
                @opcache_invalidate($this->cacheFile, true);
            }
        }

        return $this->hydrate($found);
    }

    private function stamp(): string
    {
        $parts = [Forumwright::version(), is_file($this->installedJson) ? (string) filemtime($this->installedJson) : '-'];
        foreach (glob($this->extensionsPath.'/*/extension.json') ?: [] as $file) {
            $parts[] = $file.':'.filemtime($file);
        }

        return md5(implode('|', $parts));
    }

    /** @return array<string, array<string, mixed>> */
    private function scanFolders(): array
    {
        $found = [];
        foreach (glob($this->extensionsPath.'/*/extension.json') ?: [] as $manifest) {
            $dir = dirname($manifest);
            $json = json_decode((string) file_get_contents($manifest), true);
            if (! is_array($json) || ! is_string($json['id'] ?? null) || ! preg_match('/^[a-z0-9][a-z0-9-]{1,63}$/', $json['id'])) {
                $this->log->warning("Ignoring {$manifest}: it needs an \"id\" of lowercase letters, digits and dashes.");

                continue;
            }
            $autoload = [];
            foreach ((array) ($json['autoload'] ?? []) as $prefix => $sub) {
                if (is_string($prefix) && is_string($sub)) {
                    $autoload[rtrim($prefix, '\\').'\\'] = $dir.'/'.trim($sub, '/');
                }
            }
            try {
                $found[$json['id']] = [
                    'id' => $json['id'],
                    'name' => (string) ($json['name'] ?? $json['id']),
                    'version' => (string) ($json['version'] ?? '0.0.0'),
                    'path' => $dir,
                    'requires' => (string) ($json['requires']['forumwright'] ?? ''),
                    'source' => 'folder',
                    'extendFile' => $dir.'/'.(string) ($json['extend'] ?? 'extend.php'),
                    'autoload' => $autoload,
                    'description' => (string) ($json['description'] ?? ''),
                    ...Extension::face($json),
                ];
            } catch (Throwable $e) { // a list where a word belongs: this runs before anything is isolated, so it would stop every page
                $this->log->warning("Ignoring {$manifest}: one of its lines isn’t the kind of thing it has to be (".$e->getMessage().').');
            }
        }

        return $found;
    }

    /** @return array<string, array<string, mixed>> */
    private function scanComposer(): array
    {
        if (! is_file($this->installedJson)) {
            return [];
        }
        $installed = json_decode((string) file_get_contents($this->installedJson), true);
        $packages = $installed['packages'] ?? $installed ?? [];
        $vendorDir = dirname($this->installedJson, 2);
        $found = [];
        foreach (is_array($packages) ? $packages : [] as $pkg) {
            $extra = $pkg['extra']['forumwright'] ?? null;
            if (! is_array($extra) || ! is_string($pkg['name'] ?? null)) {
                continue;
            }
            try {
                $id = (string) ($extra['id'] ?? str_replace('/', '-', $pkg['name']));
                $dir = realpath($vendorDir.'/composer/'.($pkg['install-path'] ?? '../'.$pkg['name'])) ?: $vendorDir.'/'.$pkg['name'];
                $one = [
                    'id' => $id,
                    'name' => (string) ($extra['name'] ?? $pkg['name']),
                    'version' => (string) ($pkg['version'] ?? '0.0.0'),
                    'path' => $dir,
                    // What it needs stands where every package says it. A line of its own under extra goes first.
                    'requires' => (string) ($extra['requires'] ?? $pkg['require']['forumwright/core'] ?? ''),
                    'source' => 'composer',
                    'extendFile' => $dir.'/'.(string) ($extra['extend'] ?? 'extend.php'),
                    'autoload' => [], // Composer autoloads its own packages
                    'description' => (string) ($pkg['description'] ?? ''),
                    ...Extension::face($extra, $pkg['name']),
                ];
                $found[$id] = $one;
            } catch (Throwable $e) { // as for a folder: left out, and the site goes on
                $this->log->warning("Ignoring the package {$pkg['name']}: one of the lines about it in composer.json isn’t the kind of thing it has to be (".$e->getMessage().').');
            }
        }

        return $found;
    }

    /**
     * @param  array<string, array<string, mixed>>  $rows
     * @return array<string, Extension>
     */
    private function hydrate(array $rows): array
    {
        $out = [];
        foreach ($rows as $id => $r) {
            $out[$id] = new Extension(
                id: (string) $r['id'], name: (string) $r['name'], version: (string) $r['version'], path: (string) $r['path'],
                requires: (string) $r['requires'], source: (string) $r['source'], extendFile: (string) $r['extendFile'],
                autoload: (array) $r['autoload'], description: (string) $r['description'],
                icon: (string) ($r['icon'] ?? 'grid'), color: (string) ($r['color'] ?? '#1d6aa5'),
            );
        }

        return $out;
    }
}
