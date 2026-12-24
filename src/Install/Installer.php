<?php

namespace Forumwright\Install;

use Forumwright\Mail\MailSetup;
use Forumwright\Support\Release;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PDO;
use RuntimeException;
use Throwable;

/**
 * The web installer's work: is this a fresh copy, does the server have what Forumwright needs, can it reach the
 * database, and then the install itself (settings written, database built, the owner account made). Once done,
 * FW_INSTALLING is false and the installer never answers again.
 */
final class Installer
{
    private static ?bool $installing = null;

    /** The oldest PHP the download runs on. Composer's platform (composer.json), index.php and artisan say the same. */
    public const PHP = '8.3.0';

    public const EXTENSIONS = ['pdo', 'mbstring', 'openssl', 'tokenizer', 'xml', 'ctype', 'json', 'fileinfo', 'gd', 'intl', 'bcmath', 'curl'];

    public const DRIVERS = ['mysql' => ['MySQL', 'pdo_mysql', 3306], 'mariadb' => ['MariaDB', 'pdo_mysql', 3306], 'pgsql' => ['PostgreSQL', 'pdo_pgsql', 5432], 'sqlite' => ['SQLite (small sites, trying it out)', 'pdo_sqlite', 0]];

    /** A fresh copy: no app key yet, or marked as installing. Cheap: runs on every request until installed. */
    public static function installing(): bool
    {
        // Decided once per request: prepare() makes the app key part-way through the first one.
        return self::$installing ??= (string) config('app.key') === '' || (bool) config('forumwright.installing');
    }

    /** For tests and long-running workers: decide again. */
    public static function forget(): void
    {
        self::$installing = null;
    }

    /** Before anything else on a fresh copy: an app key (written to .env, made from .env.example if missing), and nothing that needs the database. */
    public static function prepare(): void
    {
        // Only a web visit makes the key: a build or a server's own commands (composer's package:discover runs artisan) must never
        // bake one into a copy that's then handed out.
        if ((string) config('app.key') === '' && ! app()->runningInConsole()) {
            $key = EnvFile::locked(function (): string {
                $new = 'base64:'.base64_encode(random_bytes(32));
                if (($text = EnvFile::read()) === null) {
                    return $new; // it's there, but we may not read it: never write over it
                }
                // Somebody else's first visit may have been a moment earlier: then it's their key.
                if (($key = EnvFile::key($text)) !== '') {
                    return $key;
                }
                $text = trim($text) === '' ? (string) @file_get_contents(base_path('.env.example')) : $text;
                if ($text !== '') {
                    EnvFile::write(EnvFile::with($text, ['APP_KEY' => $new, 'FW_INSTALLING' => 'true', 'APP_ENV' => 'production', 'APP_DEBUG' => 'false']));
                }

                return $new;
            });
            config(['app.key' => $key]);
        }
        // A fixed cookie name: the site name (which Laravel names the cookie after) changes during the install.
        config(['session.cookie' => 'forumwright_install', 'session.driver' => 'file', 'cache.default' => 'file', 'queue.default' => 'sync', 'app.debug' => false]);
    }

    /** @return list<array{label: string, ok: bool, fix: ?string}> */
    public static function requirements(): array
    {
        $out = [['label' => 'PHP '.self::PHP.' or newer (this server: '.PHP_VERSION.')', 'ok' => version_compare(PHP_VERSION, self::PHP, '>='), 'fix' => 'Ask your host to switch this site to PHP 8.3 or newer.']];
        foreach (self::EXTENSIONS as $ext) {
            $out[] = ['label' => 'PHP extension: '.$ext, 'ok' => extension_loaded($ext), 'fix' => 'Turn on the '.$ext.' extension in your host’s PHP settings.'];
        }
        $drivers = array_filter(self::DRIVERS, fn ($d) => extension_loaded($d[1]));
        // Most hosts have MySQL or MariaDB: say so when only its driver is missing.
        $mysql = extension_loaded('pdo_mysql');
        $out[] = ['label' => 'A database driver (MySQL/MariaDB, PostgreSQL or SQLite)', 'ok' => $drivers !== [], 'fix' => 'Turn on pdo_mysql (most hosts) in your PHP settings.',
            'note' => $drivers !== [] && ! $mysql ? 'MySQL and MariaDB can’t be used yet. Most hosts have one of them: turn on pdo_mysql in your PHP settings, then reload this page.' : null];
        foreach (['storage' => storage_path(), 'bootstrap/cache' => base_path('bootstrap/cache')] as $name => $path) {
            $out[] = ['label' => 'The '.$name.' folder can be written to', 'ok' => is_dir($path) && is_writable($path), 'fix' => 'Make '.$name.' writable by the web server (permissions 775).'];
        }
        $env = base_path('.env');
        $out[] = ['label' => 'The settings file (.env) can be written', 'ok' => is_file($env) ? is_writable($env) : is_writable(base_path()), 'fix' => 'Make the site’s main folder (or its .env file) writable, for the install only.'];

        return $out;
    }

    /**
     * The database the Docker image set up (FW_DB_PRESET), when it answers: the installer then only confirms it.
     *
     * @return array<string, mixed>|null
     */
    public static function presetDatabase(): ?array
    {
        if (! config('forumwright.db_preset')) {
            return null;
        }
        $name = (string) config('database.default');
        $c = (array) config('database.connections.'.$name);
        $db = ['driver' => (string) ($c['driver'] ?? $name), 'host' => (string) ($c['host'] ?? ''), 'port' => (int) ($c['port'] ?? 0),
            'database' => (string) ($c['database'] ?? ''), 'username' => (string) ($c['username'] ?? ''), 'password' => (string) ($c['password'] ?? ''),
            'prefix' => (string) ($c['prefix'] ?? '')];

        return array_key_exists($db['driver'], self::DRIVERS) && self::testDatabase($db) === null ? self::rightKind($db) : null;
    }

    /** @param array<string, mixed> $db */
    public static function testDatabase(array $db): ?string
    {
        try {
            self::connect($db)->getPdo()->query('select 1');

            return null;
        } catch (Throwable $e) {
            return mb_substr(preg_replace('/\(SQL:.*$/s', '', $e->getMessage()) ?? $e->getMessage(), 0, 300);
        }
    }

    /**
     * MySQL or MariaDB, as the server itself says: many people can't tell which one their host has, both answer to either, and
     * with the wrong one the install stops halfway through its tables.
     *
     * @param  array<string, mixed>  $db  one that connects
     * @return array<string, mixed>
     */
    public static function rightKind(array $db): array
    {
        if (! in_array($db['driver'], ['mysql', 'mariadb'], true)) {
            return $db;
        }

        return ['driver' => self::kind((string) self::connect($db)->scalar('select version()'))] + $db;
    }

    /** What a server's version text says it is: "8.4.3", or "11.4.4-MariaDB-ubu2404". */
    public static function kind(string $version): string
    {
        return stripos($version, 'mariadb') === false ? 'mysql' : 'mariadb';
    }

    /**
     * The install: settings, database, owner. Returns null, or what went wrong.
     *
     * @param  array<string, mixed>  $db
     * @param  array{name: string, url: string, handle: string, display_name: string, email: string, password_hash: string}  $site
     * @param  array<string, mixed>|null  $mail  how to send email (Mail\MailSetup's shape, its password encrypted), or null: skipped
     */
    public static function install(array $db, array $site, ?array $mail = null): ?string
    {
        if ($error = self::testDatabase($db)) {
            return $error;
        }
        $db = self::rightKind($db);
        $driver = (string) $db['driver'];
        $sqlite = $driver === 'sqlite' ? self::sqlitePath() : null;
        try {
            self::writeEnv(array_filter([
                'APP_NAME' => $site['name'], 'APP_URL' => rtrim($site['url'], '/'), 'APP_ENV' => 'production', 'APP_DEBUG' => 'false',
                'DB_CONNECTION' => $driver, 'DB_HOST' => $sqlite ? null : (string) $db['host'], 'DB_PORT' => $sqlite ? null : (string) $db['port'],
                'DB_DATABASE' => $sqlite ?? (string) $db['database'], 'DB_USERNAME' => $sqlite ? null : (string) $db['username'],
                'DB_PASSWORD' => $sqlite ? null : (string) $db['password'], 'DB_PREFIX' => (string) ($db['prefix'] ?? ''),
                'SESSION_DRIVER' => 'database', 'CACHE_STORE' => 'database', 'QUEUE_CONNECTION' => 'database',
                // The Docker image runs a queue worker; everywhere else the cron line works through the queue.
                'FW_CRON_QUEUE' => config('forumwright.db_preset') ? 'false' : 'true',
            ], fn ($v) => $v !== null));
            config(['database.default' => 'fw_install', 'database.connections.fw_install' => self::config($db)]);
            DB::purge('fw_install');
            Artisan::call('migrate', ['--force' => true, '--database' => 'fw_install']);
            $conn = DB::connection('fw_install');
            $owner = $conn->table('roles')->where('key', 'owner')->value('id');
            $uid = $conn->table('users')->insertGetId([
                'handle' => Str::lower($site['handle']), 'display_name' => $site['display_name'], 'email' => Str::lower($site['email']),
                'password' => $site['password_hash'], 'email_verified_at' => now(), 'trust_level' => 4, 'created_at' => now(), 'updated_at' => now(),
            ]);
            if ($owner) {
                $conn->table('role_user')->insert(['role_id' => $owner, 'user_id' => $uid, 'created_at' => now()]);
            }
            $conn->table('settings')->updateOrInsert(['key' => 'site.name'], ['value' => json_encode($site['name'])]);
            if ($mail !== null) {
                foreach ([MailSetup::KEY => $mail, 'mail.tested_at' => now()->toIso8601String()] as $key => $value) {
                    $conn->table('settings')->updateOrInsert(['key' => $key], ['value' => json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
                }
            }
            try {
                Artisan::call('storage:link');
            } catch (Throwable) {
                // Some shared hosts forbid symlinks: uploads then need public/storage copied by hand (the README says how).
            }
            Release::settle(); // the database is this version's
            self::writeEnv(['FW_INSTALLING' => 'false']);
            SetupCode::forget();
            foreach (['config:clear', 'route:clear'] as $command) {
                try {
                    Artisan::call($command);
                } catch (Throwable) {
                    // Nothing cached: nothing to clear.
                }
            }

            return null;
        } catch (Throwable $e) {
            report($e);

            return mb_substr($e->getMessage(), 0, 300);
        }
    }

    /** @param array<string, mixed> $db */
    private static function connect(array $db): Connection
    {
        config(['database.connections.fw_install_test' => self::config($db)]);
        DB::purge('fw_install_test');

        return DB::connection('fw_install_test');
    }

    /**
     * @param  array<string, mixed>  $db
     * @return array<string, mixed>
     */
    private static function config(array $db): array
    {
        $driver = array_key_exists((string) ($db['driver'] ?? ''), self::DRIVERS) ? (string) $db['driver'] : 'mysql';
        if ($driver === 'sqlite') {
            $path = self::sqlitePath();
            if (! is_file($path)) {
                @touch($path);
            }

            return ['driver' => 'sqlite', 'database' => $path, 'prefix' => (string) ($db['prefix'] ?? ''), 'foreign_key_constraints' => true];
        }

        return ['driver' => $driver, 'host' => (string) ($db['host'] ?? '127.0.0.1'), 'port' => (int) ($db['port'] ?? self::DRIVERS[$driver][2]),
            'database' => (string) ($db['database'] ?? ''), 'username' => (string) ($db['username'] ?? ''), 'password' => (string) ($db['password'] ?? ''),
            'prefix' => (string) ($db['prefix'] ?? ''), 'charset' => $driver === 'pgsql' ? 'utf8' : 'utf8mb4',
            'collation' => $driver === 'pgsql' ? null : 'utf8mb4_unicode_ci', 'options' => [PDO::ATTR_TIMEOUT => 5]];
    }

    private static function sqlitePath(): string
    {
        return storage_path('app/private/forumwright.sqlite');
    }

    /**
     * Set keys in .env, keeping everything else (and its comments) as it was.
     *
     * @param  array<string, string>  $values
     */
    public static function writeEnv(array $values): void
    {
        if (! EnvFile::locked(fn () => ($text = EnvFile::read()) !== null && EnvFile::write(EnvFile::with($text, $values)))) {
            throw new RuntimeException('The settings file (.env) couldn’t be saved. Is the disk full, or may the web server not read and write it?');
        }
    }
}
