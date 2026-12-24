<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sharing: how many followers elsewhere a post went to, what the bridge and Bluesky say about each bridged account
 * (the community is owner 0), and which posts the community sent to Bluesky and what became of them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $t) {
            $t->unsignedInteger('fed_reach')->nullable(); // empty: never counted (older posts, or not shared)
        });
        Schema::create('fed_bluesky_accounts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('owner_id')->unique(); // a member, or 0 for the community
            $t->timestamp('asked_at')->nullable();
            $t->timestamp('confirmed_at')->nullable(); // first seen on Bluesky
            $t->timestamp('checked_at')->nullable();
            $t->unsignedInteger('followers')->default(0);
            $t->text('feed')->nullable(); // its latest posts there, as JSON
            $t->string('note', 600)->nullable(); // the last thing the bridge told them
            $t->timestamp('note_at')->nullable();
        });
        Schema::create('fed_bluesky_posts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('post_id')->unique(); // no foreign key: a purged post still has to be taken down there
            $t->boolean('own')->default(false); // posted by the community itself, not passed on
            $t->timestamp('sent_at')->nullable();
            $t->timestamp('reached_at')->nullable(); // the bridge took it
            $t->timestamp('seen_at')->nullable(); // found on Bluesky
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fed_bluesky_posts');
        Schema::dropIfExists('fed_bluesky_accounts');
        Schema::table('posts', fn (Blueprint $t) => $t->dropColumn('fed_reach'));
    }
};
