<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Each erased account: what is still being removed (its files, posts, other servers' copies), and when it was
        // done. Only the empty account's number, so it says nothing about who it was.
        Schema::create('erasures', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->unique();
            $t->string('asked_by', 8); // self | staff | server (their own server said the account is gone)
            $t->boolean('with_posts')->default(false);
            $t->text('files')->nullable(); // still on disk: [[disk, path], …]
            $t->text('steps')->nullable(); // still to do, by name
            $t->unsignedInteger('tries')->default(0);
            $t->timestamp('next_at')->nullable()->index(); // null: nothing left
            $t->timestamp('created_at')->nullable();
            $t->timestamp('finished_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('erasures');
    }
};
