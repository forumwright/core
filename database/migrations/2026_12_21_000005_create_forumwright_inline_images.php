<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pictures inside a post or reply's text (pasted, dropped or picked in the editor). Each belongs to its uploader
 * until a post or reply takes it; then it's seen by exactly who can see that post. Unused ones go after a day.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inline_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('post_id')->nullable()->constrained('posts')->cascadeOnDelete();
            $table->foreignId('reply_id')->nullable()->constrained('replies')->cascadeOnDelete();
            // In the address with the id, so pictures can't be found by counting.
            $table->string('token', 24);
            $table->string('path');
            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
            $table->unsignedInteger('bytes');
            $table->timestamp('created_at')->nullable();
            $table->index(['user_id', 'post_id']);
            $table->index(['post_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inline_images');
    }
};
