<?php

namespace Forumwright\Extensions;

use Forumwright\Backup\Backups;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * The shape of the site's tables. MySQL and MariaDB can't undo a table change, so what an extension's migrations added is
 * found by comparing the shape before and after. Changed rows can't be seen this way: Backups::restoreChanged()
 * finds those.
 */
final class Structure
{
    /** @return array<string, array{columns: array<string, string>, indexes: array<string, string>, foreign: array<string, string>}> */
    public static function read(): array
    {
        $out = [];
        foreach (app(Backups::class)->tables() as $table) {
            $columns = $indexes = $foreign = [];
            foreach (Schema::getColumns($table) as $c) {
                $columns[$c['name']] = $c['type'].'|'.($c['nullable'] ? 'null' : '').'|'.($c['default'] ?? '');
            }
            foreach (Schema::getIndexes($table) as $i) {
                $indexes[$i['name']] = ($i['unique'] ? 'unique' : 'index').'|'.implode(',', $i['columns']);
            }
            foreach (Schema::getForeignKeys($table) as $f) {
                $foreign[$f['name'] ?? implode(',', $f['columns'])] = implode(',', $f['columns']).'|'.$f['foreign_table'];
            }
            $out[$table] = ['columns' => $columns, 'indexes' => $indexes, 'foreign' => $foreign];
        }

        return $out;
    }

    /**
     * What is there now and wasn't before.
     *
     * @param  array<string, array{columns: array<string, string>, indexes: array<string, string>, foreign: array<string, string>}>  $before
     * @param  array<string, array{columns: array<string, string>, indexes: array<string, string>, foreign: array<string, string>}>  $now
     * @return array{tables: list<string>, columns: array<string, list<string>>}
     */
    public static function added(array $before, array $now): array
    {
        $columns = [];
        foreach (array_intersect_key($now, $before) as $table => $shape) {
            if ($new = array_keys(array_diff_key($shape['columns'], $before[$table]['columns']))) {
                $columns[$table] = $new;
            }
        }

        return ['tables' => array_keys(array_diff_key($now, $before)), 'columns' => $columns];
    }

    /**
     * Take out what was added since. True when the shape is as it was; false when something was changed or removed, which
     * only the backup can bring back.
     *
     * @param  array<string, array{columns: array<string, string>, indexes: array<string, string>, foreign: array<string, string>}>  $before
     */
    public static function undo(array $before): bool
    {
        try {
            $now = self::read();
            self::drop(self::added($before, $now), $now, $before);

            return self::read() == $before;
        } catch (Throwable $e) {
            Disk::log($e);

            return false;
        }
    }

    /**
     * @param  array{tables: list<string>, columns: array<string, list<string>>}  $what
     * @param  array<string, array{columns: array<string, string>, indexes: array<string, string>, foreign: array<string, string>}>  $now
     * @param  array<string, array{columns: array<string, string>, indexes: array<string, string>, foreign: array<string, string>}>|null  $before  also take out the keys and indexes that weren't there
     */
    public static function drop(array $what, array $now, ?array $before = null): void
    {
        $sqlite = DB::getDriverName() === 'sqlite';
        // Keys first, or the tables and columns they hold on to can't go.
        foreach ($now as $table => $shape) {
            foreach ($shape['foreign'] as $name => $key) {
                [$columns, $to] = explode('|', $key, 2);
                $new = $before !== null && isset($before[$table]) && ! isset($before[$table]['foreign'][$name]);
                $on = array_intersect(explode(',', $columns), $what['columns'][$table] ?? []) !== [];
                if ($new || $on || (in_array($to, $what['tables'], true) && ! in_array($table, $what['tables'], true))) {
                    Schema::table($table, fn (Blueprint $t) => $t->dropForeign($sqlite ? explode(',', $columns) : $name));
                }
            }
            foreach ($shape['indexes'] as $name => $index) {
                [$kind, $columns] = explode('|', $index, 2);
                $new = $before !== null && isset($before[$table]) && ! isset($before[$table]['indexes'][$name]);
                if (isset($what['columns'][$table]) || $new) {
                    if ($new || array_intersect(explode(',', $columns), $what['columns'][$table]) !== []) {
                        Schema::table($table, fn (Blueprint $t) => $kind === 'unique' ? $t->dropUnique($name) : $t->dropIndex($name));
                    }
                }
            }
        }
        Schema::disableForeignKeyConstraints();
        try {
            foreach (array_reverse(array_keys($now)) as $table) {
                if (in_array($table, $what['tables'], true)) {
                    Schema::drop($table);
                }
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }
        foreach ($what['columns'] as $table => $columns) {
            $there = array_values(array_intersect($columns, array_keys($now[$table]['columns'] ?? [])));
            if ($there !== []) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn($there));
            }
        }
    }
}
