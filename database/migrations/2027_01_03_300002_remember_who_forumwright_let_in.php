<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A moderator's yes to someone from another network stays with that person, also when what they wrote is deleted. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('fed_remote_actors', 'approved_at')) {
            Schema::table('fed_remote_actors', fn (Blueprint $t) => $t->timestamp('approved_at')->nullable()); // when something of theirs was last let in; empty: the next one can wait for a moderator
        }
        // Until now it was: something of theirs can be seen.
        $seen = fn (string $table) => fn ($q) => $q->selectRaw('1')->from($table)->whereColumn($table.'.user_id', 'fed_remote_actors.user_id')->whereNull($table.'.hidden_at');
        DB::table('fed_remote_actors')->whereNotNull('user_id')->whereNull('blocked_at')->whereNull('approved_at')
            ->where(fn ($q) => $q->whereExists($seen('replies'))->orWhereExists($seen('posts')))->update(['approved_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('fed_remote_actors', fn (Blueprint $t) => $t->dropColumn('approved_at'));
    }
};
