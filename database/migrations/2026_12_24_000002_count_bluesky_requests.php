<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** How many times we asked the bridge for a member, so we can stop and tell them. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fed_bluesky_accounts', fn (Blueprint $t) => $t->unsignedTinyInteger('tries')->default(1));
    }

    public function down(): void
    {
        Schema::table('fed_bluesky_accounts', fn (Blueprint $t) => $t->dropColumn('tries'));
    }
};
