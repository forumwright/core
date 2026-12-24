<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Edits: who last changed a post or reply (its author, or a moderator). When is edited_at, there from the start. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['posts', 'replies'] as $t) {
            Schema::table($t, fn (Blueprint $table) => $table->foreignId('edited_by')->nullable()->constrained('users')->nullOnDelete());
        }
    }

    public function down(): void
    {
        foreach (['posts', 'replies'] as $t) {
            Schema::table($t, fn (Blueprint $table) => $table->dropConstrainedForeignId('edited_by'));
        }
    }
};
