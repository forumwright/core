<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Groups and what's in them. One post model, short or long: kind = post (a quick share) or thread
 * (with a title). Replies nest two levels: a reply's parent is always a top-level reply. Counters are
 * denormalised (unsigned, moved with CASE), and hot_rank is stored so Hot is one indexed sort.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('groups', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 60)->unique();
            $table->string('name', 80);
            $table->string('tagline', 160)->nullable();
            $table->text('about')->nullable();
            $table->text('rules')->nullable(); // one rule per line
            $table->string('category', 40)->nullable();
            $table->string('color', 7)->default('#1e3a8a');
            $table->string('visibility', 10)->default('public'); // public | private
            $table->string('join_question', 200)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('members_count')->default(0);
            $table->unsignedInteger('posts_count')->default(0);
            $table->timestamp('last_post_at')->nullable();
            $table->timestamps();
            $table->index(['visibility', 'members_count']);
        });

        Schema::create('group_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_id')->constrained('groups')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('role', 12)->default('member'); // owner | moderator | member
            $table->string('state', 10)->default('active'); // active | pending
            $table->string('answer', 500)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->unique(['group_id', 'user_id']);
            $table->index(['group_id', 'state', 'id']);
            $table->index(['user_id', 'state']);
        });

        Schema::create('posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_id')->constrained('groups')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 8)->default('post'); // post | thread
            $table->string('title', 160)->nullable();
            $table->text('body');
            $table->string('flair', 20)->nullable(); // question | critique | …
            $table->unsignedInteger('score')->default(0);
            $table->unsignedInteger('replies_count')->default(0);
            $table->double('hot_rank')->default(0);
            $table->timestamp('last_reply_at')->nullable();
            $table->unsignedBigInteger('solved_reply_id')->nullable();
            $table->timestamp('pinned_at')->nullable();
            $table->timestamp('locked_at')->nullable();
            $table->timestamp('hidden_at')->nullable();
            $table->string('hidden_reason', 255)->nullable();
            $table->timestamp('edited_at')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'hidden_at', 'hot_rank']);
            $table->index(['group_id', 'hidden_at', 'id']);
            $table->index(['group_id', 'hidden_at', 'score']);
            $table->index(['user_id', 'id']);
        });

        Schema::create('post_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained('posts')->cascadeOnDelete();
            $table->string('path');
            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
            $table->unsignedTinyInteger('position')->default(0);
        });

        Schema::create('replies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained('posts')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('replies')->cascadeOnDelete();
            $table->text('body');
            $table->unsignedInteger('score')->default(0);
            $table->unsignedInteger('children_count')->default(0);
            $table->timestamp('hidden_at')->nullable();
            $table->string('hidden_reason', 255)->nullable();
            $table->timestamp('edited_at')->nullable();
            $table->timestamps();
            $table->index(['post_id', 'parent_id', 'id']);
            $table->index(['user_id', 'id']);
        });

        Schema::create('votes', function (Blueprint $table) {
            $table->id();
            $table->string('subject_type', 8); // post | reply
            $table->unsignedBigInteger('subject_id');
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->unique(['subject_type', 'subject_id', 'user_id']);
            $table->index(['user_id', 'subject_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('votes');
        Schema::dropIfExists('replies');
        Schema::dropIfExists('post_images');
        Schema::dropIfExists('posts');
        Schema::dropIfExists('group_members');
        Schema::dropIfExists('groups');
    }
};
