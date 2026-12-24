<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a member chose not to see: people, words, tags, threads and groups. Silent (nobody is told), and unlike a
 * block it changes nothing for the other side.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_mutes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('kind', 10); // person, word, tag, thread, group
            $table->string('value', 60);
            $table->timestamp('created_at')->nullable();
            $table->unique(['user_id', 'kind', 'value']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_mutes');
    }
};
