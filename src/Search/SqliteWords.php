<?php

namespace Forumwright\Search;

use Illuminate\Support\Facades\DB;
use Pdo\Sqlite;

/**
 * SQLite has no full-text index we could count on, and its "like" knows upper and lower case only for a to z. So it gets
 * "regexp" from PHP, and search finds the same as on the other databases. It reads every text: fine for a trial or a small site.
 */
final class SqliteWords
{
    /** Before a query that uses "regexp". Does nothing on the other databases: MySQL and MariaDB have it, PostgreSQL writes ~*. */
    public static function teach(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }
        $pdo = DB::connection()->getPdo();
        $regexp = fn (?string $pattern, ?string $text): int => (int) preg_match('/'.$pattern.'/iu', (string) $text);
        $pdo instanceof Sqlite ? $pdo->createFunction('regexp', $regexp, 2) : $pdo->sqliteCreateFunction('regexp', $regexp, 2); // PHP 8.3 has the second one only
    }

    /** A word that starts with this. */
    public static function start(string $term): string
    {
        return '(?<![\p{L}\p{N}])'.preg_quote($term, '/');
    }
}
