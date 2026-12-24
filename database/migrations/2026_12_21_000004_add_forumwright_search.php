<?php

use Forumwright\Content\RichText;
use Forumwright\Search\Search;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Search: a plain-text copy of every post and reply (kept in step by the models), with full-text indexes on
 * MariaDB/MySQL and PostgreSQL alike. Existing posts and replies are filled in here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->text('search_text')->nullable();
        });
        Schema::table('replies', function (Blueprint $table) {
            $table->text('search_text')->nullable();
        });
        foreach (['posts', 'replies'] as $table) {
            DB::table($table)->orderBy('id')->select(['id', 'body'])->chunkById(500, function ($rows) use ($table) {
                foreach ($rows as $row) {
                    DB::table($table)->where('id', $row->id)->update(['search_text' => RichText::plain((string) $row->body)]);
                }
            });
        }
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            Schema::table('posts', fn (Blueprint $table) => $table->fullText(['title', 'search_text']));
            Schema::table('replies', fn (Blueprint $table) => $table->fullText(['search_text']));
        } elseif (DB::getDriverName() === 'pgsql') {
            // PostgreSQL: one expression index each, with a missing title read as empty (a plain index would skip
            // the row). Named from the connection's prefix so two installs sharing a database never collide.
            $prefix = DB::getTablePrefix();
            foreach (Search::PG_INDEXES as $name => [$table, $expr]) {
                DB::statement('create index '.$prefix.$name.' on '.$prefix.$table.' using gin ('.$expr.')');
            }
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            foreach (array_keys(Search::PG_INDEXES) as $name) {
                DB::statement('drop index if exists '.DB::getTablePrefix().$name);
            }
        }
        Schema::table('replies', function (Blueprint $table) {
            if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
                $table->dropFullText(['search_text']);
            }
            $table->dropColumn('search_text');
        });
        Schema::table('posts', function (Blueprint $table) {
            if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
                $table->dropFullText(['title', 'search_text']);
            }
            $table->dropColumn('search_text');
        });
    }
};
