<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the spam check has learned from moderators: link domains (and exact texts) that were in posts removed as
 * spam. A new member's post that carries one is held for review instead of going up.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('spam_signals', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 10); // domain, text
            $table->string('value', 191);
            $table->unsignedInteger('hits')->default(1);
            $table->foreignId('learned_from')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['kind', 'value']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('spam_signals');
    }
};
