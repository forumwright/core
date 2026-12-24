<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Which posts and replies went out to other servers, and every server each member, group and the community ever had
 * a follower on (kept when they unfollow): what's needed to ask for the copies back.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fed_notes', function (Blueprint $t) {
            $t->id();
            $t->char('type', 1); // p: a post, r: a reply
            $t->unsignedBigInteger('note_id'); // no foreign keys: a purged post still has to be taken down elsewhere
            $t->unsignedBigInteger('post_id')->index(); // itself, or the post it answers
            $t->unsignedBigInteger('author_id')->index();
            $t->unsignedBigInteger('group_id')->nullable()->index();
            $t->boolean('early')->default(false); // from before this record: who got it isn't known
            $t->timestamp('taken_at')->nullable(); // being taken back; the row goes once every Delete is queued
            $t->unique(['type', 'note_id']);
        });
        Schema::table('fed_keys', function (Blueprint $t) {
            $t->timestamp('needed_until')->nullable(); // Deletes are still going out: servers may ask for the key
        });
        Schema::create('fed_reached', function (Blueprint $t) {
            $t->id();
            $t->string('owner_type', 10); // user, group, site; early: every server known when this record began
            $t->unsignedBigInteger('owner_id');
            $t->string('inbox', 500);
            $t->char('inbox_hash', 64);
            $t->unique(['owner_type', 'owner_id', 'inbox_hash']);
        });

        // Nothing can have gone out before we knew anyone elsewhere. Everything since may have: a Delete for
        // something a server never had is ignored there.
        $first = DB::table('fed_remote_actors')->min('created_at');
        if ($first === null) {
            return;
        }
        $inboxes = [];
        foreach (DB::table('fed_remote_actors')->select(['id', 'inbox', 'shared_inbox'])->lazyById(500) as $r) {
            $inboxes[(string) ($r->shared_inbox ?: $r->inbox)] = true;
        }
        foreach (array_chunk(array_keys($inboxes), 200) as $chunk) {
            DB::table('fed_reached')->insertOrIgnore(array_map(fn (string $i) => ['owner_type' => 'early', 'owner_id' => 0, 'inbox' => $i, 'inbox_hash' => hash('sha256', $i)], $chunk));
        }
        DB::table('fed_followers')->join('fed_remote_actors', 'fed_remote_actors.id', '=', 'fed_followers.remote_actor_id')
            ->select(['fed_followers.id', 'fed_followers.owner_type', 'fed_followers.owner_id', 'fed_remote_actors.inbox', 'fed_remote_actors.shared_inbox'])
            ->chunkById(200, fn ($rows) => DB::table('fed_reached')->insertOrIgnore($rows->map(function ($r) {
                $inbox = (string) ($r->shared_inbox ?: $r->inbox);

                return ['owner_type' => $r->owner_type, 'owner_id' => $r->owner_id, 'inbox' => $inbox, 'inbox_hash' => hash('sha256', $inbox)];
            })->all()), 'fed_followers.id', 'id');
        $keep = function ($rows, string $type): void {
            DB::table('fed_notes')->insertOrIgnore($rows->map(fn ($r) => ['type' => $type, 'note_id' => $r->id, 'post_id' => $r->post_id, 'author_id' => $r->user_id, 'group_id' => $r->group_id, 'early' => true])->all());
        };
        DB::table('posts')->join('users', 'users.id', '=', 'posts.user_id')->whereNull('users.fed_remote_actor_id')->whereNull('posts.fed_object')->where('posts.created_at', '>=', $first)
            ->select(['posts.id', 'posts.id as post_id', 'posts.user_id', 'posts.group_id'])->chunkById(500, fn ($rows) => $keep($rows, 'p'), 'posts.id', 'id');
        DB::table('replies')->join('users', 'users.id', '=', 'replies.user_id')->join('posts', 'posts.id', '=', 'replies.post_id')->whereNull('users.fed_remote_actor_id')->whereNull('replies.fed_object')->where('replies.created_at', '>=', $first)
            ->select(['replies.id', 'replies.post_id', 'replies.user_id', 'posts.group_id'])->chunkById(500, fn ($rows) => $keep($rows, 'r'), 'replies.id', 'id');
    }

    public function down(): void
    {
        Schema::table('fed_keys', fn (Blueprint $t) => $t->dropColumn('needed_until'));
        Schema::dropIfExists('fed_reached');
        Schema::dropIfExists('fed_notes');
    }
};
