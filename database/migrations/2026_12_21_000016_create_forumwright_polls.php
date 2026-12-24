<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Polls on a discussion or group post: the question, its options (with running counts), and who voted for what. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('polls', function (Blueprint $t) {
            $t->id();
            $t->foreignId('post_id')->unique()->constrained('posts')->cascadeOnDelete();
            $t->string('question', 200);
            $t->unsignedTinyInteger('max_choices')->default(1);
            $t->boolean('public_votes')->default(false);
            $t->timestamp('ends_at')->nullable();
            $t->unsignedInteger('voters_count')->default(0);
            $t->timestamps();
        });
        Schema::create('poll_options', function (Blueprint $t) {
            $t->id();
            $t->foreignId('poll_id')->constrained('polls')->cascadeOnDelete();
            $t->string('text', 120);
            $t->unsignedTinyInteger('position');
            $t->unsignedInteger('votes_count')->default(0);
        });
        Schema::create('poll_votes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('poll_id')->constrained('polls')->cascadeOnDelete();
            $t->foreignId('option_id')->constrained('poll_options')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->timestamp('created_at');
            $t->unique(['option_id', 'user_id']);
            $t->index(['poll_id', 'user_id']);
        });
        // Lists show a "Poll" badge from the post row itself.
        Schema::table('posts', fn (Blueprint $t) => $t->boolean('has_poll')->default(false));
    }

    public function down(): void
    {
        Schema::table('posts', fn (Blueprint $t) => $t->dropColumn('has_poll'));
        Schema::dropIfExists('poll_votes');
        Schema::dropIfExists('poll_options');
        Schema::dropIfExists('polls');
    }
};
