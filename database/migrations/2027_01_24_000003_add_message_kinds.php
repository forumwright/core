<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A message can be something other than words (Pro: a call). Its body still says it in words, so it reads well without the part that draws it. */
return new class extends Migration
{
    public function up(): void
    {
        // One at a time: an update can be cut off between the two, and is then run again.
        if (! Schema::hasColumn('messages', 'kind')) {
            Schema::table('messages', fn (Blueprint $table) => $table->string('kind', 24)->nullable());
        }
        if (! Schema::hasColumn('messages', 'meta')) {
            Schema::table('messages', fn (Blueprint $table) => $table->json('meta')->nullable());
        }
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropColumn(['kind', 'meta']);
        });
    }
};
