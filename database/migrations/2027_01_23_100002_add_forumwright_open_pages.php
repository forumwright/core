<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Pages and courses the owner still shows to strangers while the community is closed (Door\Openings). */
return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        foreach (['pages', 'courses'] as $table) {
            if (! Schema::hasColumn($table, 'open_when_closed')) {
                Schema::table($table, fn (Blueprint $t) => $t->boolean('open_when_closed')->default(false));
            }
        }
    }

    public function down(): void
    {
        foreach (['pages', 'courses'] as $table) {
            if (Schema::hasColumn($table, 'open_when_closed')) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn('open_when_closed'));
            }
        }
    }
};
