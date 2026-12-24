<?php

namespace Forumwright\Import;

use Forumwright\Settings\Settings;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Where an import comes from: an old forum's database (Flarum, phpBB, XenForo, Discourse), Circle's API (a token)
 * or Skool's members export (a CSV file), as an admin entered it. Passwords and tokens are kept encrypted.
 */
final class ImportSource
{
    public const KEY = 'import.source';

    /** What can be imported, and each one's usual database and table prefix. */
    public const SOURCES = [
        'flarum' => ['name' => 'Flarum', 'driver' => 'mysql', 'prefix' => '', 'class' => FlarumImporter::class],
        'phpbb' => ['name' => 'phpBB', 'driver' => 'mysql', 'prefix' => 'phpbb_', 'class' => PhpbbImporter::class],
        'xenforo' => ['name' => 'XenForo', 'driver' => 'mysql', 'prefix' => 'xf_', 'class' => XenforoImporter::class],
        'discourse' => ['name' => 'Discourse', 'driver' => 'pgsql', 'prefix' => '', 'class' => DiscourseImporter::class],
        'circle' => ['name' => 'Circle', 'driver' => 'api', 'prefix' => '', 'class' => CircleImporter::class],
        'skool' => ['name' => 'Skool', 'driver' => 'csv', 'prefix' => '', 'class' => SkoolImporter::class],
    ];

    /** Where Skool's members export is kept until the import is forgotten. */
    public const SKOOL_CSV = 'imports/skool-members.csv';

    public const DRIVERS = ['mysql' => 'MySQL', 'mariadb' => 'MariaDB', 'pgsql' => 'PostgreSQL'];

    public function __construct(private readonly Settings $settings) {}

    /** @return array{source: string, driver: string, host: string, port: int, database: string, username: string, prefix: string, avatars_from: string, keep_staff: bool, has_password: bool, owner_id: int, has_csv: bool} */
    public function details(): array
    {
        $d = (array) ($this->settings->get(self::KEY) ?? []);

        return ['source' => array_key_exists((string) ($d['source'] ?? ''), self::SOURCES) ? (string) $d['source'] : 'flarum', 'driver' => (string) ($d['driver'] ?? 'mysql'), 'host' => (string) ($d['host'] ?? '127.0.0.1'), 'port' => (int) ($d['port'] ?? 3306),
            'database' => (string) ($d['database'] ?? ''), 'username' => (string) ($d['username'] ?? ''), 'prefix' => (string) ($d['prefix'] ?? ''),
            'avatars_from' => (string) ($d['avatars_from'] ?? ''), 'keep_staff' => (bool) ($d['keep_staff'] ?? true), 'has_password' => ! empty($d['password']),
            'owner_id' => (int) ($d['owner_id'] ?? 0), 'has_csv' => Storage::disk('local')->exists(self::SKOOL_CSV)];
    }

    /** @param array<string, mixed> $d */
    public function save(array $d): void
    {
        $old = (array) ($this->settings->get(self::KEY) ?? []);
        $password = (string) ($d['password'] ?? '');
        $new = [
            'source' => array_key_exists((string) ($d['source'] ?? ''), self::SOURCES) ? (string) $d['source'] : 'flarum',
            'driver' => array_key_exists((string) ($d['driver'] ?? ''), self::DRIVERS) ? $d['driver'] : 'mysql',
            'host' => (string) ($d['host'] ?? '127.0.0.1'), 'port' => (int) ($d['port'] ?? 3306), 'database' => (string) ($d['database'] ?? ''),
            'username' => (string) ($d['username'] ?? ''), 'prefix' => (string) ($d['prefix'] ?? ''),
            'avatars_from' => (string) ($d['avatars_from'] ?? ''), 'keep_staff' => (bool) ($d['keep_staff'] ?? true),
            'owner_id' => (int) ($d['owner_id'] ?? ($old['owner_id'] ?? 0)),
        ];
        // A saved password goes only where it was meant to: another server, database or login needs its own.
        $same = collect(['source', 'driver', 'host', 'port', 'database', 'username'])->every(fn (string $k) => ($old[$k] ?? null) === $new[$k]);
        $this->settings->set(self::KEY, $new + ['password' => $password !== '' ? Crypt::encryptString($password) : ($same ? $old['password'] ?? '' : '')]);
    }

    public function forget(): void
    {
        $this->settings->set(self::KEY, null);
        Storage::disk('local')->delete(self::SKOOL_CSV);
    }

    public function connection(): Connection
    {
        $d = (array) ($this->settings->get(self::KEY) ?? []);
        $password = '';
        if (! empty($d['password'])) {
            try {
                $password = Crypt::decryptString((string) $d['password']);
            } catch (\Throwable) {
            }
        }
        config(['database.connections.fw_import' => [
            'driver' => (string) ($d['driver'] ?? 'mysql'), 'host' => (string) ($d['host'] ?? '127.0.0.1'), 'port' => (int) ($d['port'] ?? 3306),
            'database' => (string) ($d['database'] ?? ''), 'username' => (string) ($d['username'] ?? ''), 'password' => $password,
            'prefix' => (string) ($d['prefix'] ?? ''), 'charset' => ($d['driver'] ?? '') === 'pgsql' ? 'utf8' : 'utf8mb4',
            'collation' => ($d['driver'] ?? '') === 'pgsql' ? null : 'utf8mb4_unicode_ci', 'options' => [\PDO::ATTR_TIMEOUT => 5],
        ]]);
        DB::purge('fw_import');

        return DB::connection('fw_import');
    }

    public function importer(): ForumImporter
    {
        $d = $this->details();
        $class = self::SOURCES[$d['source']]['class'];
        $options = ['keep_staff' => $d['keep_staff'], 'avatars_from' => $d['avatars_from'], 'owner_id' => $d['owner_id']];
        // Circle and Skool aren't databases: the importer gets the site's own connection (unused) and its token or file.
        if ($d['source'] === 'circle') {
            return new $class(DB::connection(), $options + ['token' => $this->secret()]);
        }
        if ($d['source'] === 'skool') {
            return new $class(DB::connection(), $options + ['csv' => Storage::disk('local')->path(self::SKOOL_CSV)]);
        }

        return new $class($this->connection(), $options);
    }

    /** The saved password or API token, decrypted. */
    private function secret(): string
    {
        $d = (array) ($this->settings->get(self::KEY) ?? []);
        try {
            return ! empty($d['password']) ? Crypt::decryptString((string) $d['password']) : '';
        } catch (\Throwable) {
            return '';
        }
    }
}
