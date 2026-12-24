<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Who waits for approval is counted on every admin page: from an index, not by reading every member. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasIndex('users', ['awaiting_approval_at'])) {
            Schema::table('users', fn (Blueprint $t) => $t->index('awaiting_approval_at'));
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('users', ['awaiting_approval_at'])) {
            Schema::table('users', fn (Blueprint $t) => $t->dropIndex(['awaiting_approval_at']));
        }
    }
};
