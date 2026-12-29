<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a page says about itself in numbers, where it says so, and when the page itself was last read.
 *
 * Every step looks whether it's done, so a run that was cut off is finished by running it again.
 */
return new class extends Migration
{
    /** MariaDB can't take a change to a table back anyway, and PostgreSQL would lose every finished step. */
    public $withinTransaction = false;

    public function up(): void
    {
        // page_at comes last: while it's missing, nothing has read a page the new way yet.
        foreach (['numbers_url' => 'text', 'numbers' => 'text'] as $column => $type) { // numbers: JSON, cleaned by OEmbed
            if (! Schema::hasColumn('link_previews', $column)) {
                Schema::table('link_previews', fn (Blueprint $t) => $t->{$type}($column)->nullable());
            }
        }
        if (! Schema::hasColumn('link_previews', 'page_at')) {
            // From now on this counts the tries that failed since the last one that worked.
            DB::table('link_previews')->where('status', 'ready')->update(['attempts' => 0]);
            // Nothing found then may be something now (YouTube): looked at again when somebody links it.
            DB::table('link_previews')->where('status', 'none')->delete();
            Schema::table('link_previews', fn (Blueprint $t) => $t->timestamp('page_at')->nullable());
        }
        DB::table('link_previews')->where('status', 'ready')->whereNull('page_at')->update(['page_at' => DB::raw(DB::getQueryGrammar()->wrap('fetched_at'))]);
    }

    public function down(): void
    {
        foreach (['numbers_url', 'numbers', 'page_at'] as $column) {
            if (Schema::hasColumn('link_previews', $column)) {
                Schema::table('link_previews', fn (Blueprint $t) => $t->dropColumn($column));
            }
        }
    }
};
