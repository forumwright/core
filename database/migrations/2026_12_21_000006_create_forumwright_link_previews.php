<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Link previews: the title, words and picture of a page someone linked to, fetched once in the background (never
 * while a page is being shown) and shared by every post that links to it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('link_previews', function (Blueprint $table) {
            $table->id();
            $table->char('url_hash', 64)->unique();
            $table->text('url');
            // pending, ready, none (nothing to show) or failed (tried again later, a few times)
            $table->string('status', 12)->default('pending');
            $table->string('title', 200)->nullable();
            $table->string('description', 300)->nullable();
            $table->string('site_name', 80)->nullable();
            $table->string('image_path')->nullable();
            $table->string('image_token', 24)->nullable();
            $table->unsignedSmallInteger('image_width')->nullable();
            $table->unsignedSmallInteger('image_height')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('fetched_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('link_previews');
    }
};
