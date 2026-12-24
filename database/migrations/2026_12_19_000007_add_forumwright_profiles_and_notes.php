<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Richer profiles (pronouns, location, a website, a cover colour) and staff-only notes about a member. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('pronouns', 40)->nullable();
            $table->string('location', 80)->nullable();
            $table->string('website', 255)->nullable();
            $table->string('cover_color', 7)->nullable();
        });

        Schema::create('member_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->timestamp('created_at')->nullable();
            $table->index(['user_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_notes');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['pronouns', 'location', 'website', 'cover_color']);
        });
    }
};
