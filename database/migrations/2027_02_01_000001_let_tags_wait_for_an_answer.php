<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Whether what's asked in a tag is listed under "Waiting for an answer". Off everywhere: nothing is switched on by an update. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tags', 'waits_for_answer')) {
            Schema::table('tags', fn (Blueprint $t) => $t->boolean('waits_for_answer')->default(false));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('tags', 'waits_for_answer')) {
            Schema::table('tags', fn (Blueprint $t) => $t->dropColumn('waits_for_answer'));
        }
    }
};
