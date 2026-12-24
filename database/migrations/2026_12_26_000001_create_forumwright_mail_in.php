<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Email that comes in: the reply addresses we gave out (only a hash of each), the mail we already handled (so the same
 * one is never posted twice), replies waiting for the member to say they wrote them, and addresses they vouched for.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mail_reply_tokens', function (Blueprint $t) {
            $t->id();
            $t->string('hash', 64)->unique();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('post_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('reply_id')->nullable(); // answering a reply puts the answer under it
            $t->timestamp('expires_at')->nullable()->index();
        });
        Schema::create('mail_received', function (Blueprint $t) {
            $t->id();
            $t->string('hash', 64)->unique(); // message id and the address it was sent to
            $t->string('outcome', 12);
            $t->timestamp('created_at')->nullable()->index();
        });
        Schema::create('mail_waiting', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('post_id')->nullable()->constrained()->cascadeOnDelete(); // a reply; without one it starts a discussion
            $t->foreignId('tag_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('title')->nullable();
            $t->unsignedBigInteger('reply_id')->nullable();
            $t->unsignedBigInteger('token_id')->nullable();
            $t->string('sender');
            $t->boolean('checked')->default(false); // the mail really came from that address
            $t->string('why', 20)->nullable(); // it is theirs, but they should look at it first
            $t->text('body');
            $t->timestamp('created_at')->nullable()->index();
        });
        Schema::create('mail_senders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('email');
            $t->timestamp('created_at')->nullable();
            $t->unique(['user_id', 'email']);
        });
        foreach (['posts', 'replies'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->boolean('by_email')->default(false));
        }
    }

    public function down(): void
    {
        foreach (['posts', 'replies'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn('by_email'));
        }
        foreach (['mail_senders', 'mail_waiting', 'mail_received', 'mail_reply_tokens'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
