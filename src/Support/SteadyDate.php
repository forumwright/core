<?php

namespace Forumwright\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * For updates only. MariaDB before 10.10 gives a required date without a default one of its own, together with "on update":
 * every change to the row sets the date to now. With a default of ours it stays as it was written.
 */
final class SteadyDate
{
    public static function make(string $table, string $column): void
    {
        $now = collect(Schema::getColumns($table))->firstWhere('name', $column);
        if ($now !== null && ($now['default'] === null || self::moves($table, $column))) {
            Schema::table($table, fn (Blueprint $t) => $t->timestamp($column)->useCurrent()->change());
        }
    }

    /** Does the database itself set it to now with every change to the row? */
    public static function moves(string $table, string $column): bool
    {
        $db = DB::connection();

        return in_array($db->getDriverName(), ['mariadb', 'mysql'], true)
            && $db->table(DB::raw('information_schema.columns'))->where('table_schema', $db->getDatabaseName())
                ->where('table_name', $db->getTablePrefix().$table)->where('column_name', $column)->where('extra', 'like', '%on update%')->exists();
    }
}
