<?php

use Forumwright\Federation\Bluesky;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Other networks (the fediverse, Bluesky, and with Pro Discord, Telegram and more): where a post or reply came from,
 * where its author kept it from, and each member's answer to "Share your posts there too?".
 *
 * Every step looks whether it's done, so a run that was cut off on a big community is finished by running it again.
 */
return new class extends Migration
{
    /** MariaDB can't take a change to a table back anyway, and PostgreSQL would lose every finished step. */
    public $withinTransaction = false;

    public function up(): void
    {
        // People on a chat network have no inbox to deliver to: an actor without one is never sent anything.
        Schema::table('fed_remote_actors', fn (Blueprint $t) => $t->string('inbox', 500)->nullable()->change());
        if (! Schema::hasColumn('fed_remote_actors', 'blocked_at')) {
            Schema::table('fed_remote_actors', fn (Blueprint $t) => $t->timestamp('blocked_at')->nullable()); // a moderator doesn't want them here
        }
        foreach (['posts', 'replies'] as $table) {
            if (! Schema::hasColumn($table, 'via')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->string('via', 12)->nullable(); // the network it came from; null: written here
                    $t->string('kept_from', 100)->nullable(); // networks its author kept it from: ",discord,bluesky,"
                });
            }
        }
        if (! Schema::hasTable('network_answers')) {
            Schema::create('network_answers', function (Blueprint $t) {
                $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $t->string('network', 12);
                $t->boolean('share');
                $t->timestamps();
                $t->primary(['user_id', 'network']);
            });
        }
        foreach (['replies', 'posts'] as $table) {
            $this->fill($table);
        }
        if (! Schema::hasIndex('replies', ['post_id', 'via', 'hidden_at'])) {
            Schema::table('replies', fn (Blueprint $t) => $t->index(['post_id', 'via', 'hidden_at'])); // which networks a thread has replies from
        }
    }

    /** What already came from another server, a few hundred at a time. */
    private function fill(string $table): void
    {
        DB::table($table)->whereNotNull('fed_object_hash')->whereNull('via')->select(['id', 'user_id'])->chunkById(500, function ($rows) use ($table) {
            $bluesky = DB::table('users')->join('fed_remote_actors', 'fed_remote_actors.id', '=', 'users.fed_remote_actor_id')
                ->whereIn('users.id', $rows->pluck('user_id')->unique()->all())->where('fed_remote_actors.domain', Bluesky::DOMAIN)->pluck('users.id')->flip();
            [$there, $elsewhere] = $rows->partition(fn (object $r) => $bluesky->has($r->user_id));
            DB::table($table)->whereIn('id', $there->pluck('id')->all())->update(['via' => 'bluesky']);
            DB::table($table)->whereIn('id', $elsewhere->pluck('id')->all())->update(['via' => 'fediverse']);
        });
    }

    public function down(): void
    {
        Schema::table('replies', fn (Blueprint $t) => $t->dropIndex(['post_id', 'via', 'hidden_at']));
        Schema::dropIfExists('network_answers');
        foreach (['posts', 'replies'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn(['via', 'kept_from']));
        }
        DB::table('fed_remote_actors')->whereNull('inbox')->update(['inbox' => '']);
        Schema::table('fed_remote_actors', function (Blueprint $t) {
            $t->dropColumn('blocked_at');
            $t->string('inbox', 500)->nullable(false)->change();
        });
    }
};
