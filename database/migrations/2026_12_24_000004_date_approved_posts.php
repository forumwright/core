<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A post or reply that waits for a moderator is dated and announced when it's approved. held_at says it hasn't been
 * yet (also after a removal that may be undone); newest-first lists and threads go by date, so they need the indexes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $t) {
            $t->timestamp('held_at')->nullable();
            $t->index(['created_at', 'id']);
        });
        Schema::table('replies', function (Blueprint $t) {
            $t->timestamp('held_at')->nullable();
            $t->index(['post_id', 'parent_id', 'created_at']);
        });
        foreach (['posts', 'replies'] as $table) {
            DB::table($table)->where('hidden_reason', 'held')->update(['held_at' => DB::raw(DB::getQueryGrammar()->wrap('hidden_at'))]);
        }
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $t) {
            $t->dropIndex(['created_at', 'id']);
            $t->dropColumn('held_at');
        });
        Schema::table('replies', function (Blueprint $t) {
            $t->dropIndex(['post_id', 'parent_id', 'created_at']);
            $t->dropColumn('held_at');
        });
    }
};
