<?php

use Forumwright\Import\ForumImporter;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The first-time things a member has seen and closed (Members\FirstLooks), so none comes back on another device. */
return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        if (! Schema::hasColumn('users', 'first_looks')) {
            Schema::table('users', fn (Blueprint $t) => $t->string('first_looks', 190)->nullable());
        }
        // A site that imported before this: its date is only in the cache, so keep it now, before anything clears that.
        rescue(fn () => ForumImporter::lastStarted());
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'first_looks')) {
            Schema::table('users', fn (Blueprint $t) => $t->dropColumn('first_looks'));
        }
    }
};
