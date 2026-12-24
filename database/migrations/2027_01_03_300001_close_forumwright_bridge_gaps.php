<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the community itself does on other networks: the answers it posts on Bluesky for members who aren't there, the
 * one edit Bluesky allows, and its likes.
 */
return new class extends Migration
{
    public function up(): void
    {
        // MySQL and MariaDB keep what an interrupted update already did: running it again has to end the same.
        if (! Schema::hasColumn('fed_bluesky_posts', 'said')) {
            Schema::table('fed_bluesky_posts', fn (Blueprint $t) => $t->char('said', 64)->nullable()); // what we sent, to see whether an edit changes it
        }
        if (! Schema::hasColumn('fed_bluesky_posts', 'edited_at')) {
            Schema::table('fed_bluesky_posts', fn (Blueprint $t) => $t->timestamp('edited_at')->nullable());
        }
        // The tables first, then each index by itself: a table that's there is kept as it is, so nothing written meanwhile
        // on a site that stayed open is lost.
        if (! Schema::hasTable('fed_bluesky_answers')) {
            Schema::create('fed_bluesky_answers', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('reply_id'); // no foreign key: a purged reply still has to be taken down there
                $t->unsignedBigInteger('author_id')->nullable(); // emptied once it's being taken back
                $t->timestamp('due_at')->useCurrent(); // when it's its turn: before that it was never sent
                $t->char('said', 64)->nullable(); // as above; empty: not sent yet
                $t->timestamp('edited_at')->nullable();
                $t->timestamp('reached_at')->nullable();
                $t->timestamp('taken_at')->nullable(); // to be deleted there; the row goes once the bridge says it did
                $t->timestamp('asked_at')->nullable(); // when it was last asked to
            });
        }
        if (! Schema::hasIndex('fed_bluesky_answers', ['reply_id'], 'unique')) {
            Schema::table('fed_bluesky_answers', fn (Blueprint $t) => $t->unique('reply_id'));
        }
        foreach (['author_id', 'due_at', 'taken_at'] as $column) {
            if (! Schema::hasIndex('fed_bluesky_answers', [$column])) {
                Schema::table('fed_bluesky_answers', fn (Blueprint $t) => $t->index($column));
            }
        }
        if (! Schema::hasTable('fed_likes')) {
            Schema::create('fed_likes', function (Blueprint $t) {
                $t->char('type', 1); // p: a discussion, r: a reply
                $t->unsignedBigInteger('note_id');
                $t->unsignedBigInteger('number'); // part of the like's own address: liking again is a new one
                $t->primary(['type', 'note_id']); // in the same statement on MariaDB; PostgreSQL does all of this or nothing
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('fed_likes');
        Schema::dropIfExists('fed_bluesky_answers');
        Schema::table('fed_bluesky_posts', fn (Blueprint $t) => $t->dropColumn(['said', 'edited_at']));
    }
};
