<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['helper_months', 'helper_calls', 'helper_counts', 'helper_quiet', 'helper_feedback', 'helper_sources', 'helper_replies', 'helper_looks'];

    public function up(): void
    {
        if (Schema::hasColumn('users', 'ai_posts')) {
            return; // the last step: it's all there
        }
        // MySQL and MariaDB keep what an interrupted update already did. Nothing writes to these tables before the helper is
        // switched on, so they're made anew.
        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }
        // Every new post in a place where the helper answers, and what became of it.
        Schema::create('helper_looks', function (Blueprint $t) {
            $t->id();
            $t->string('subject', 24)->unique(); // p12, r34, or n56: "it didn't help" under reply 56. One look each, however often the queue runs.
            $t->foreignId('post_id')->constrained('posts')->cascadeOnDelete();
            $t->foreignId('reply_id')->nullable()->constrained('replies')->cascadeOnDelete();
            $t->string('did', 16)->default('new');
            $t->string('why', 24)->nullable();
            $t->json('note')->nullable(); // for staff: what's wrong, what it checked, what's missing
            $t->json('answer')->nullable(); // until it's posted or discarded
            $t->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('started_at')->nullable();
            $t->timestamp('told_at')->nullable(); // staff were notified
            $t->timestamp('created_at')->nullable();
            $t->index(['post_id', 'did']);
            $t->index(['did', 'created_at']);
            $t->index('told_at');
            $t->index('created_at');
        });
        Schema::create('helper_replies', function (Blueprint $t) {
            $t->foreignId('reply_id')->primary()->constrained('replies')->cascadeOnDelete();
            $t->foreignId('post_id')->constrained('posts')->cascadeOnDelete();
            $t->foreignId('look_id')->nullable()->constrained('helper_looks')->nullOnDelete();
            $t->foreignId('to_reply_id')->nullable()->constrained('replies')->nullOnDelete(); // null: to the post itself
            $t->string('kind', 8); // answer, ask, person
            $t->timestamp('created_at')->nullable();
        });
        Schema::create('helper_sources', function (Blueprint $t) {
            $t->id();
            $t->foreignId('reply_id')->constrained('replies')->cascadeOnDelete();
            $t->unsignedTinyInteger('number');
            $t->string('source_type', 8); // article, post, reply
            $t->unsignedBigInteger('source_id');
            $t->string('anchor', 80)->nullable();
            $t->string('heading', 200)->nullable();
            $t->unique(['reply_id', 'number']);
            $t->index(['source_type', 'source_id']);
        });
        Schema::create('helper_feedback', function (Blueprint $t) {
            $t->id();
            $t->foreignId('reply_id')->constrained('replies')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('said', 8); // helped, not, person
            $t->timestamp('created_at')->nullable();
            $t->unique(['reply_id', 'user_id']);
        });
        Schema::create('helper_quiet', function (Blueprint $t) {
            $t->foreignId('post_id')->primary()->constrained('posts')->cascadeOnDelete();
            $t->foreignId('set_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('created_at')->nullable();
        });
        Schema::create('helper_counts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->date('day');
            $t->unsignedInteger('checks')->default(0); // calls their posts set off, whatever came of them
            $t->unsignedInteger('writes')->default(0);
            $t->unique(['user_id', 'day']);
            $t->index('day');
        });
        // Money is counted in millionths of a dollar. One row per call, one per month.
        Schema::create('helper_calls', function (Blueprint $t) {
            $t->id();
            $t->char('month', 7);
            $t->string('kind', 8); // check, write, test
            $t->string('model', 60);
            $t->unsignedInteger('tokens_in')->nullable();
            $t->unsignedInteger('tokens_out')->nullable();
            $t->unsignedBigInteger('held');
            $t->unsignedBigInteger('spent')->nullable(); // null: we never heard, so all that was held counts
            $t->timestamp('created_at')->nullable();
            $t->index(['kind', 'created_at']);
            $t->index('created_at');
        });
        Schema::create('helper_months', function (Blueprint $t) {
            $t->char('month', 7)->primary();
            $t->unsignedBigInteger('counted')->default(0); // spent, plus what is held for calls that are out now
            $t->timestamp('warned_at')->nullable();
            $t->timestamp('stopped_at')->nullable();
        });
        Schema::table('users', function (Blueprint $t) {
            $t->boolean('ai_posts')->default(true); // whether AI may read what they post
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('ai_posts'));
        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }
    }
};
