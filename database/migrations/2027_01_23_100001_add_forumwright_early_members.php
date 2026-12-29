<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Who the owner lets in before the community opens (Door\Door). */
return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        if (! Schema::hasColumn('users', 'early_in_at')) {
            Schema::table('users', fn (Blueprint $t) => $t->timestamp('early_in_at')->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'early_in_at')) {
            Schema::table('users', fn (Blueprint $t) => $t->dropColumn('early_in_at'));
        }
    }
};
