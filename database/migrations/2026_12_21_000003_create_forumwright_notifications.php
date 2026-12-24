<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notifications: one row per thing to tell a member, with alike things folded together while unread
 * ("Aiko and 3 others replied to …"), and each member's email digest choice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            // reply | reply_to_reply | vote | best_answer | follow | mention
            $table->string('kind', 20);
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('post_id')->nullable()->constrained('posts')->cascadeOnDelete();
            $table->foreignId('reply_id')->nullable()->constrained('replies')->cascadeOnDelete();
            // How many alike things are folded into this row, and the latest few people (ids), newest first.
            $table->unsignedInteger('count')->default(1);
            $table->json('actors')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('emailed_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'read_at', 'updated_at']);
            $table->index(['user_id', 'kind', 'post_id', 'reply_id']);
        });

        Schema::table('users', function (Blueprint $table) {
            // instant | daily | weekly | off: when notification emails go out.
            $table->string('notify_digest', 10)->default('daily');
            // Per type: whether it shows on the site and whether it's emailed. Missing = the default.
            $table->json('notify_prefs')->nullable();
            $table->timestamp('last_digest_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['notify_digest', 'notify_prefs', 'last_digest_at']);
        });
        Schema::dropIfExists('member_notifications');
    }
};
