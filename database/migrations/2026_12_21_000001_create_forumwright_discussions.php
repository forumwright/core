<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Discussions: the open forum outside groups, organised by tags. A discussion is a post without a group,
 * so votes, replies, best answers, moderation and the editor work the same. Its main tag decides who can
 * see it and reply (tags are permission places, like groups; a child tag follows its parent unless it has
 * its own rules). Prefixes label a title ([Question], [Guide]) and can be limited to staff or some tags.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tags', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('tags')->nullOnDelete();
            $table->string('name', 60);
            $table->string('slug', 60)->unique();
            $table->string('color', 7)->default('#2b59c3');
            $table->string('description', 255)->nullable();
            $table->unsignedInteger('position')->default(0);
            // A tag inside another uses its parent's permissions unless this is on.
            $table->boolean('own_permissions')->default(false);
            $table->unsignedInteger('discussions_count')->default(0);
            $table->timestamp('last_posted_at')->nullable();
            $table->timestamps();
            $table->index(['parent_id', 'position']);
        });

        Schema::create('prefixes', function (Blueprint $table) {
            $table->id();
            $table->string('label', 30);
            $table->string('color', 7)->default('#475569');
            $table->unsignedInteger('position')->default(0);
            $table->boolean('staff_only')->default(false);
            // Set on a discussion automatically when a best answer is picked (one prefix, e.g. "Solved").
            $table->boolean('marks_solved')->default(false);
            // Only for these tags (ids); null = every tag.
            $table->json('tag_ids')->nullable();
            $table->timestamps();
        });

        Schema::table('posts', function (Blueprint $table) {
            $table->unsignedBigInteger('group_id')->nullable()->change();
            $table->foreignId('prefix_id')->nullable()->after('flair')->constrained('prefixes')->nullOnDelete();
        });

        Schema::create('post_tag', function (Blueprint $table) {
            $table->foreignId('post_id')->constrained('posts')->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained('tags')->cascadeOnDelete();
            $table->boolean('is_primary')->default(false);
            $table->primary(['post_id', 'tag_id']);
            $table->index(['tag_id', 'post_id']);
        });

        // Members follow tags: the Following tab, and (later) notifications.
        Schema::create('tag_follows', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained('tags')->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->primary(['user_id', 'tag_id']);
            $table->index('tag_id');
        });

        // "Start discussions": whoever may start threads and reply today, to begin with.
        $rows = DB::table('role_permissions')->where('permission', 'post.create')->where('scope', '')
            ->get(['role_id', 'effect'])
            ->map(fn ($r) => ['role_id' => $r->role_id, 'permission' => 'discussion.start', 'scope' => '', 'scope_id' => 0, 'effect' => $r->effect])
            ->all();
        DB::table('role_permissions')->insertOrIgnore($rows);
    }

    public function down(): void
    {
        DB::table('role_permissions')->where('permission', 'discussion.start')->delete();
        Schema::dropIfExists('tag_follows');
        Schema::dropIfExists('post_tag');
        Schema::table('posts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('prefix_id');
        });
        Schema::dropIfExists('prefixes');
        Schema::dropIfExists('tags');
    }
};
