<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 120)->primary();
            $table->longText('value');
        });

        // Local follows. accepted_at is null while a follow waits for approval (private profiles, later);
        // remote (federated) follows get their own table in weeks 8–9 so this one stays two plain foreign keys.
        Schema::create('follows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('follower_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('followee_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->unique(['follower_id', 'followee_id']);
            // Keyset pages of "followers of X" and "X follows", newest first.
            $table->index(['followee_id', 'id']);
            $table->index(['follower_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('follows');
        Schema::dropIfExists('settings');
    }
};
