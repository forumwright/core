<?php

namespace Forumwright\Extensions;

use Composer\Composer;
use Composer\DependencyResolver\Request;
use Composer\Factory;
use Composer\Installer;
use Composer\IO\BufferIO;
use Forumwright\Forumwright;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Builds a set of extensions in a new folder. Composer, called as a library, decides the versions and writes the
 * autoloader; the downloads are ours, a few seconds' worth per request. No other program is ever started, and no
 * package's scripts or plugins run.
 */
final class Builder
{
    /** Seconds of downloading per request. */
    private const BUDGET = 8;

    public function __construct(private readonly Sources $sources) {}

    /**
     * Decide the versions. Everything Forumwright ships counts as present at exactly its own version, so no extension can
     * bring another one.
     *
     * @param  array<string, string>  $require
     * @param  list<string>|null  $only  the packages that may move (none: exactly the lock), or null for all: installing one never updates the others
     * @return list<array<string, mixed>>
     */
    public function resolve(string $set, array $require, ?array $only, ?string $lockFrom): array
    {
        $this->sources->check(array_keys($require));
        $dir = $this->folder($set, $require);
        if ($only !== null && $lockFrom !== null && is_file($lockFrom)) {
            copy($lockFrom, $dir.'/composer.lock');
        } else {
            $only = null;
        }
        $io = new BufferIO;
        $code = $this->inside($dir, function (Composer $composer) use ($io, $only): int {
            $installer = Installer::create($io, $composer)->setUpdate(true)->setInstall(false)->setDevMode(false)->setPreferStable()->setRunScripts(false)->setDumpAutoloader(false)->setAudit(false);
            if ($only === []) {
                $installer->setUpdateMirrors(true); // exactly the versions in the lock (an empty list would mean "update all")
            } elseif ($only !== null) {
                $installer->setUpdateAllowList($only)->setUpdateAllowTransitiveDependencies(Request::UPDATE_LISTED_WITH_TRANSITIVE_DEPS_NO_ROOT_REQUIRE);
            }

            return $installer->run();
        }, $io);
        if ($code !== 0) {
            throw new Refused($this->plainly($io->getOutput()), $io->getOutput());
        }
        /** @var list<array<string, mixed>> $packages */
        $packages = array_values((array) (Disk::read($dir.'/composer.lock')['packages'] ?? []));
        $this->check($packages, array_keys($require));

        return $packages;
    }

    /**
     * The set without some of its extensions, and without what only those needed. It asks no source and fits nothing together:
     * whatever else is wrong with a set, an extension can always be taken out of it.
     *
     * @param  array<string, string>  $require  what stays
     * @return list<array<string, mixed>>
     */
    public function without(string $set, array $require, string $from): array
    {
        $dir = $this->folder($set, $require);
        $lock = Disk::read(Sets::path($from).'/composer.lock');
        /** @var list<array<string, mixed>> $packages */
        $packages = array_values((array) ($lock['packages'] ?? []));
        $keep = [];
        $needed = array_keys($require);
        while (($name = array_pop($needed)) !== null) {
            foreach ($packages as $p) {
                $is = [$p['name'] => 1] + (array) ($p['replace'] ?? []) + (array) ($p['provide'] ?? []);
                if (isset($is[$name]) && ! isset($keep[$p['name']])) {
                    $keep[$p['name']] = true;
                    $needed = [...$needed, ...array_keys((array) ($p['require'] ?? []))];
                }
            }
        }
        $packages = array_values(array_filter($packages, fn ($p) => isset($keep[$p['name']])));
        Disk::put($dir.'/composer.lock', ['packages' => $packages] + $lock);

        return $packages;
    }

    /** @param array<string, string> $require */
    private function folder(string $set, array $require): string
    {
        $dir = Sets::path($set);
        Disk::remove($dir, Sets::root());
        Disk::folder($dir);
        [$replace, $provide] = $this->shipped();
        Disk::put($dir.'/composer.json', [
            'name' => 'forumwright/site-extensions', 'version' => '1.0.0', 'require' => (object) $require, 'replace' => $replace, 'provide' => (object) $provide,
            'repositories' => $this->sources->repositories(), 'prefer-stable' => true,
            'config' => ['allow-plugins' => false, 'prepend-autoloader' => false, 'platform-check' => false, 'optimize-autoloader' => true, 'autoloader-suffix' => 'Fw'.$set, 'secure-http' => ! app()->environment('local', 'testing')],
        ]);

        return $dir;
    }

    /**
     * Download and unpack what isn't there yet, for a few seconds. A package the live set has already is copied.
     *
     * @param  list<array<string, mixed>>  $packages
     * @param  list<string>  $have
     * @return list<string> what's there now
     */
    public function fetch(string $set, array $packages, array $have, ?string $from): array
    {
        $began = microtime(true);
        $old = [];
        foreach ($from === null ? [] : (array) (Disk::read(Sets::path($from).'/composer.lock')['packages'] ?? []) as $p) {
            $old[$p['name']] = $this->mark($p);
        }
        foreach ($packages as $p) {
            $name = (string) $p['name'];
            if (in_array($name, $have, true)) {
                continue;
            }
            if (microtime(true) - $began > self::BUDGET) {
                break;
            }
            $target = Sets::path($set).'/vendor/'.$name;
            Disk::remove($target, Sets::root()); // what a killed request left
            Disk::folder(dirname($target));
            if ($from !== null && ($old[$name] ?? null) === $this->mark($p) && is_dir($copy = Sets::path($from).'/vendor/'.$name)) {
                if (! File::copyDirectory($copy, $target)) {
                    throw new RuntimeException($name.' couldn’t be copied. Is the disk full?');
                }
            } else {
                $this->download($p, $target, Sets::path($set));
            }
            $have[] = $name;
        }

        return $have;
    }

    /** @param list<array<string, mixed>> $packages */
    public function autoload(string $set, array $packages): void
    {
        $dir = Sets::path($set);
        Disk::put($dir.'/vendor/composer/installed.json', ['packages' => array_map(fn ($p) => $p + ['install-path' => '../'.$p['name']], $packages), 'dev' => false, 'dev-package-names' => []]);
        $this->inside($dir, function (Composer $composer): void {
            $generator = $composer->getAutoloadGenerator();
            $generator->setDevMode(false);
            $generator->setRunScripts(false);
            $generator->dump($composer->getConfig(), $composer->getRepositoryManager()->getLocalRepository(), $composer->getPackage(), $composer->getInstallationManager(), 'composer', true, null, $composer->getLocker());
        }, new BufferIO);
        if (! is_file($dir.'/vendor/autoload.php')) {
            throw new RuntimeException('The list of the extensions’ files couldn’t be written. Is the disk full?');
        }
        $found = [];
        foreach ($packages as $p) {
            if (($p['type'] ?? '') !== 'forumwright-extension') {
                continue;
            }
            $id = Sets::idFor((string) $p['name']);
            if (isset($found[$id])) {
                throw new Refused($p['name'].' and '.$found[$id]['package'].' would both be known as “'.$id.'”, so they can’t be installed together.');
            }
            if (! is_file($dir.'/vendor/'.$p['name'].'/extend.php')) {
                throw new Refused($p['name'].' has no extend.php, so it isn’t a complete Forumwright extension.');
            }
            $found[$id] = ['id' => $id, 'package' => $p['name'], 'name' => (string) ($p['extra']['forumwright']['name'] ?? $p['name']), 'version' => ltrim((string) $p['version'], 'v'),
                'requires' => (string) ($p['require']['forumwright/core'] ?? ''), 'description' => (string) ($p['description'] ?? ''), ...Extension::face((array) ($p['extra']['forumwright'] ?? []), (string) $p['name'])];
        }
        Disk::put($dir.'/extensions.json', array_values($found)); // last: a set without it is never used
    }

    /** @return array{array<string, string>, array<string, string>} what Forumwright ships: name => version, and what those stand in for */
    private function shipped(): array
    {
        $installed = Disk::read(base_path('vendor/composer/installed.json'));
        $dev = array_flip((array) ($installed['dev-package-names'] ?? []));
        $replace = $provide = [];
        foreach ((array) ($installed['packages'] ?? []) as $p) {
            $version = ltrim((string) ($p['version'] ?? ''), 'v');
            if (! isset($p['name']) || isset($dev[$p['name']]) || str_starts_with($version, 'dev-')) {
                continue;
            }
            $replace[$p['name']] = $version;
            foreach ((array) ($p['replace'] ?? []) as $name => $constraint) {
                $replace[$name] ??= $constraint === 'self.version' ? $version : (string) $constraint;
            }
            foreach ((array) ($p['provide'] ?? []) as $name => $constraint) {
                $provide[$name] = (string) $constraint;
            }
        }
        $replace['forumwright/core'] = Forumwright::version();

        return [$replace, $provide];
    }

    /**
     * Composer reads its folder from the process and its settings from $_SERVER: both are put back afterwards.
     *
     * @template T
     *
     * @param  callable(Composer): T  $do
     * @return T
     */
    private function inside(string $dir, callable $do, BufferIO $io): mixed
    {
        $home = Job::dir().'/composer';
        Disk::folder($home);
        $env = ['COMPOSER_HOME' => $home, 'COMPOSER_CACHE_DIR' => $home.'/cache', 'COMPOSER_NO_INTERACTION' => '1', 'COMPOSER_AUTH' => $this->sources->auth()];
        $was = array_intersect_key($_SERVER, $env);
        $cwd = getcwd();
        $_SERVER = $env + $_SERVER;
        chdir($dir);
        try {
            return $do((new Factory)->createComposer($io, $dir.'/composer.json', true, $dir, true, true));
        } finally {
            $_SERVER = $was + array_diff_key($_SERVER, $env);
            if ($cwd !== false) {
                chdir($cwd);
            }
        }
    }

    /**
     * @param  list<array<string, mixed>>  $packages
     * @param  list<string>  $asked
     */
    private function check(array $packages, array $asked): void
    {
        foreach ($packages as $p) {
            if (in_array($p['name'], $asked, true) && (($p['type'] ?? '') !== 'forumwright-extension' || ! isset($p['require']['forumwright/core']))) {
                throw new Refused($p['name'].' isn’t a Forumwright extension.');
            }
            if (! preg_match('~^[a-z0-9][a-z0-9_.-]*/[a-z0-9][a-z0-9_.-]*$~', (string) $p['name']) || in_array('..', explode('/', (string) $p['name']), true)) {
                throw new Refused('“'.$p['name'].'” isn’t a name a package can have.');
            }
            if (($p['type'] ?? '') === 'metapackage') {
                continue;
            }
            if (($p['dist']['type'] ?? '') !== 'zip' || ! Sources::safe((string) ($p['dist']['url'] ?? ''))) {
                throw new Refused($p['name'].' has no zip download over https, so it can’t be installed here. Its author can fix that.');
            }
        }
    }

    /** @param array<string, mixed> $p */
    private function mark(array $p): string
    {
        return $p['version'].'|'.($p['dist']['reference'] ?? '').'|'.($p['dist']['shasum'] ?? '').'|'.($p['dist']['url'] ?? '');
    }

    /** @param array<string, mixed> $p */
    private function download(array $p, string $target, string $work): void
    {
        if (($p['type'] ?? '') === 'metapackage') {
            Disk::folder($target);

            return;
        }
        $name = (string) $p['name'];
        $file = $work.'/download.zip';
        try {
            $this->sources->request((string) $p['dist']['url'])->timeout(120)->connectTimeout(10)->retry(2, 500)->withOptions(['sink' => $file, 'allow_redirects' => ['max' => 5, 'protocols' => ['https']]])->get((string) $p['dist']['url'])->throw();
        } catch (Throwable $e) {
            throw new RuntimeException($name.' couldn’t be downloaded: '.mb_substr($e->getMessage(), 0, 200));
        }
        if (($p['dist']['shasum'] ?? '') !== '' && ! hash_equals((string) $p['dist']['shasum'], (string) @sha1_file($file))) {
            throw new RuntimeException($name.'’s download doesn’t match its checksum, so it wasn’t used.');
        }
        $zip = new ZipArchive;
        if ($zip->open($file) !== true) {
            throw new RuntimeException($name.'’s download isn’t a complete zip.');
        }
        $top = null;
        $bytes = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = (array) $zip->statIndex($i);
            $path = (string) ($entry['name'] ?? '');
            $parts = explode('/', rtrim($path, '/'));
            if ($path === '' || str_contains($path, '\\') || str_contains($path, "\0") || array_intersect($parts, ['', '.', '..']) !== []) {
                throw new RuntimeException($name.'’s download has a file with an unsafe name, so it wasn’t used.');
            }
            $first = count($parts) > 1 || str_ends_with($path, '/') ? $parts[0] : '';
            $top = $i === 0 ? $first : ($top === $first ? $top : '');
            $bytes += (int) ($entry['size'] ?? 0);
        }
        $free = function_exists('disk_free_space') ? @disk_free_space($work) : false;
        if ($free !== false && $free < $bytes + 20 * 1024 * 1024) {
            throw new RuntimeException('There isn’t enough free disk space to unpack '.$name.'.');
        }
        $unpacked = $work.'/unpacking';
        Disk::remove($unpacked, Sets::root());
        Disk::folder($unpacked);
        $ok = $zip->extractTo($unpacked);
        // A full disk can cut files short without a word.
        for ($i = 0; $ok && $i < $zip->numFiles; $i++) {
            $entry = (array) $zip->statIndex($i);
            $ok = str_ends_with((string) $entry['name'], '/') || @filesize($unpacked.'/'.$entry['name']) === $entry['size'];
        }
        $zip->close();
        @unlink($file);
        if (! $ok || ! rename($unpacked.($top ? '/'.$top : ''), $target)) {
            throw new RuntimeException($name.' couldn’t be unpacked. Is the disk full?');
        }
        Disk::remove($unpacked, Sets::root());
    }

    /** Composer's explanation is for developers: say the common reasons in plain words (the original is kept as the detail). */
    private function plainly(string $output): string
    {
        // Composer itself refuses what has a known security problem. What Forumwright ships is never asked about here (it counts
        // as present), so this is always about an extension or something only it brings.
        if (preg_match('~(?:Root composer\.json|(\S+/\S+) \S+) requires (\S+/\S+) [^\n]*?found [^\n]*? affected by security advisories~', $output, $m)) {
            return $m[1] === '' ? "{$m[2]} has a known security problem, and there’s no repaired version for this site yet."
                : "{$m[1]} needs {$m[2]}, which has a known security problem, and there’s no repaired version it can use. Ask its maker for an update.";
        }
        if (preg_match('~(\S+/\S+) \S+ requires forumwright/core (\S.*?) ->~', $output, $m)) {
            return $m[1].' needs '.Needs::words('Forumwright', $m[2], Forumwright::version()).', and this site runs '.Forumwright::version().'.';
        }
        if (preg_match('~(\S+/\S+) \S+ requires php (\S.*?) ->~', $output, $m)) {
            return $m[1].' needs '.Needs::words('PHP', $m[2], PHP_VERSION).', and this server has '.PHP_VERSION.'.';
        }
        if (preg_match('~(\S+/\S+) \S+ requires (ext-\S+) ~', $output, $m)) {
            return $m[1].' needs the PHP extension '.substr($m[2], 4).', which this server doesn’t have.';
        }
        if (preg_match('~(\S+/\S+) \S+ requires (\S+/\S+) (\S.*?) ->~', $output, $m)) {
            return $m[1].' needs '.Needs::words($m[2], $m[3]).', which doesn’t fit with what Forumwright or your other extensions use.';
        }
        if (preg_match('~requires (\S+/\S+).*could not be found~', $output, $m)) {
            return 'There’s no extension called '.rtrim($m[1], ',').'.';
        }

        return 'These extensions don’t fit together, or with this version of Forumwright.';
    }
}
