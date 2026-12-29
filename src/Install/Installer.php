<?php

namespace Forumwright\Install;

use Forumwright\Errors\Face;
use Forumwright\Import\ImportedAreas;
use Forumwright\Mail\MailSetup;
use Forumwright\Members\Zones;
use Forumwright\Settings\Settings;
use Forumwright\Support\Release;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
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

    /** How a message starts when the database didn't answer. Any other is about what's in it. */
    public const NO_ANSWER = 'Couldn’t connect: ';

    /** Which install wrote the owner, until it's finished: that one may come back to it. */
    private const MARK = 'install.setup';

    /**
     * The database the Docker image set up (FW_DB_PRESET): when testDatabase() has nothing to say, the installer only confirms it.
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

        return array_key_exists($db['driver'], self::DRIVERS) ? $db : null;
    }

    /** @param array<string, mixed> $db */
    public static function testDatabase(array $db): ?string
    {
        try {
            $conn = self::connect($db);
            $conn->getPdo()->query('select 1');

            return self::taken($conn);
        } catch (Throwable $e) {
            return self::NO_ANSWER.mb_substr(preg_replace('/\(SQL:.*$/s', '', $e->getMessage()) ?? $e->getMessage(), 0, 300);
        }
    }

    /** Why this database can't be used, though it answers, or null. */
    private static function taken(Connection $conn): ?string
    {
        $prefix = $conn->getTablePrefix();
        $docker = (bool) config('forumwright.db_preset'); // no form there: nobody picked this database

        return match (true) {
            self::hasStrangeTables($conn) => match (true) {
                $docker => 'This database already has tables of another program in it. Forumwright needs an empty one.',
                $prefix === '' => 'This database already has tables of another program in it. Use an empty one, or type a table prefix, like fw_.',
                default => 'This database already has tables of another program that start with “'.$prefix.'”. Type another prefix, or use an empty database.',
            },
            self::members($conn)?->exists() && ! self::isThisInstall($conn) => 'There’s already a community in this database. '.($docker
                ? 'With Docker, the storage volume and the .env in it belong together with the database. Did you move or restore it? Then bring its storage volume back too, and there’s nothing to set up.'
                : 'Use an empty one, or type another table prefix. Did you move it here? Then copy its .env file too, and there’s nothing to set up.'),
            default => null,
        };
    }

    /** This site's own members, without people from other networks and erased accounts. Null: no such table yet. */
    private static function members(Connection $conn): ?Builder
    {
        $schema = $conn->getSchemaBuilder();
        if (! $schema->hasTable('users')) {
            return null;
        }

        return $conn->table('users')->whereNull('anonymized_at')
            ->when($schema->hasColumn('users', 'fed_remote_actor_id'), fn (Builder $q) => $q->whereNull('fed_remote_actor_id'));
    }

    private static function isThisInstall(Connection $conn): bool
    {
        return $conn->getSchemaBuilder()->hasTable('settings')
            && $conn->table('settings')->where('key', self::MARK)->value('value') === json_encode(self::mark());
    }

    /** From the .env's own key: the same for this install when it comes back, another one for any other. */
    private static function mark(): string
    {
        return hash_hmac('sha256', self::MARK, (string) config('app.key'));
    }

    /**
     * Are another program's tables where ours would go? Then the install would stop halfway, at the first name both use, or a later
     * version would. Our own from an install that was cut off are fine: it goes on where it stopped.
     */
    private static function hasStrangeTables(Connection $conn): bool
    {
        $schema = $conn->getSchemaBuilder();
        $prefix = $conn->getTablePrefix();
        $there = array_filter($schema->getTableListing($schema->getCurrentSchemaName(), false), fn (string $table) => str_starts_with($table, $prefix));
        if ($there === []) {
            return false;
        }
        if (! in_array($prefix.'migrations', $there, true) || ! $schema->hasColumn('migrations', 'migration')) {
            return true;
        }
        $ran = $conn->table('migrations')->pluck('migration')->all();
        $known = array_filter($ran, fn (string $name) => is_file(__DIR__.'/../../database/migrations/'.basename($name).'.php'));
        // Laravel's own first ones have the same names in every program made with it. One more of ours proves it's ours, whatever Pro or
        // an extension noted beside it. Without one, a single name we don't have is another program's,
        // and so are members that aren't like ours.
        $proof = array_filter($known, fn (string $name) => ! str_starts_with($name, '0001_01_01_'));

        return $proof === [] && (count($known) < count($ran) || ($schema->hasTable('users') && ! $schema->hasColumn('users', 'anonymized_at')));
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
     * @param  array{name: string, url: string, handle: string, display_name: string, email: string, password_hash: string, time_zone?: string|null}  $site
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
            // All of it or nothing. And one install at a time: a second one waits here, and then finds the first one's owner.
            $conn->transaction(function () use ($conn, $site, $mail) {
                $owner = $conn->table('roles')->where('key', 'owner')->lockForUpdate()->value('id');
                if ($taken = self::taken($conn)) {
                    throw new RuntimeException($taken);
                }
                $row = [
                    'handle' => Str::lower($site['handle']), 'display_name' => $site['display_name'], 'email' => Str::lower($site['email']),
                    'password' => $site['password_hash'], 'email_verified_at' => now(), 'trust_level' => 4, 'created_at' => now(), 'updated_at' => now(),
                ];
                // Cut off after this, this same install comes back: its owner is there, and what was typed last counts.
                if ($uid = self::members($conn)?->orderBy('id')->value('id')) {
                    $conn->table('users')->where('id', $uid)->update($row);
                } else {
                    $uid = $conn->table('users')->insertGetId($row);
                }
                if ($owner) {
                    $conn->table('role_user')->updateOrInsert(['role_id' => $owner, 'user_id' => $uid], ['created_at' => now()]);
                }
                // Every discussion needs a tag: without one, nobody could post, not even the owner.
                if ($conn->table('tags')->doesntExist()) {
                    $first = $conn->table('tags')->insertGetId(['name' => 'General', 'slug' => 'general', 'description' => 'Anything that doesn’t have a tag of its own.',
                        'color' => '#2b59c3', 'position' => 0, 'created_at' => now(), 'updated_at' => now()]);
                    $conn->table('settings')->updateOrInsert(['key' => ImportedAreas::FIRST_TAG], ['value' => json_encode($first)]);
                }
                $settings = ['site.name' => $site['name'], self::MARK => self::mark()] + (($site['time_zone'] ?? null) === null ? [] : [Zones::SITE => $site['time_zone']]) + ($mail === null ? [] : [MailSetup::KEY => MailSetup::unnamed($mail, $site['name']), 'mail.tested_at' => now()->toIso8601String()]);
                foreach ($settings as $key => $value) {
                    $conn->table('settings')->updateOrInsert(['key' => $key], ['value' => json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
                }
            });
            try {
                Artisan::call('storage:link');
            } catch (Throwable) {
                // Some shared hosts forbid symlinks: uploads then need public/storage copied by hand (the README says how).
            }
            Release::settle(); // the database is this version's
            Face::keep(new Settings($conn));
            self::writeEnv(['FW_INSTALLING' => 'false']);
            $conn->table('settings')->where('key', self::MARK)->delete();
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
