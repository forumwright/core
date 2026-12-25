<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Each member's time zone (Members\Zones), and whether they chose it themselves: then nobody asks them about it again. */
return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        if (! Schema::hasColumn('users', 'time_zone')) {
            Schema::table('users', fn (Blueprint $t) => $t->string('time_zone', 64)->nullable());
        }
        if (! Schema::hasColumn('users', 'time_zone_fixed')) {
            Schema::table('users', fn (Blueprint $t) => $t->boolean('time_zone_fixed')->default(false));
        }
    }

    public function down(): void
    {
        foreach (['time_zone', 'time_zone_fixed'] as $column) {
            if (Schema::hasColumn('users', $column)) {
                Schema::table('users', fn (Blueprint $t) => $t->dropColumn($column));
            }
        }
    }
};
