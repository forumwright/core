<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dossier: the professional side of a profile. One row per member (headline, current role, open to, who sees
 * each section), their timeline/certificates/languages/links as entries, and their skills.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dossiers', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained('users')->cascadeOnDelete();
            $table->string('headline', 120)->nullable();
            $table->string('current_role', 120)->nullable();
            $table->json('open_to')->nullable();
            // Section => everyone | members | me.
            $table->json('visibility')->nullable();
            $table->timestamps();
        });

        Schema::create('dossier_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            // work | education | certificate | language | link
            $table->string('kind', 16);
            $table->string('title', 120);
            $table->string('org', 120)->nullable();
            $table->string('location', 80)->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->text('description')->nullable();
            $table->string('url', 500)->nullable();
            $table->string('cefr', 6)->nullable();
            $table->unsignedTinyInteger('level')->nullable();
            $table->string('image_path')->nullable();
            // Links only: never shown more widely than the Links section.
            $table->string('visibility', 10)->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
            $table->index(['user_id', 'kind', 'position']);
        });

        Schema::create('dossier_skills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('category', 60)->nullable();
            $table->unsignedTinyInteger('level')->default(50);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
            $table->unique(['user_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dossier_skills');
        Schema::dropIfExists('dossier_entries');
        Schema::dropIfExists('dossiers');
    }
};
