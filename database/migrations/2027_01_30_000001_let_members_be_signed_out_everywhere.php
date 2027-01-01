<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The moment a member was signed out on every device. A session from before it is over, wherever sessions are kept.
 * One empty column: no row is rewritten, so it's quick on a large table. A run that was cut off can start over.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'signed_out_at')) {
            Schema::table('users', fn (Blueprint $t) => $t->timestamp('signed_out_at')->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'signed_out_at')) {
            Schema::table('users', fn (Blueprint $t) => $t->dropColumn('signed_out_at'));
        }
    }
};
