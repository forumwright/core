<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A group's banner picture, and which part of it shows (0 top, 100 bottom). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('groups', function (Blueprint $t) {
            $t->string('banner_path')->nullable();
            $t->unsignedTinyInteger('banner_focus')->default(50);
        });
    }

    public function down(): void
    {
        Schema::table('groups', fn (Blueprint $t) => $t->dropColumn(['banner_path', 'banner_focus']));
    }
};
