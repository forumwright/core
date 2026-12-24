<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reactions: one row each, and the counts kept on the post or reply itself, so a page with reactions asks for nothing
 * more than one without. Each step looks whether it's done, so a run that was cut off is finished by running it again.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        if (! Schema::hasTable('reactions')) {
            Schema::create('reactions', function (Blueprint $t) {
                $t->id();
                $t->string('subject_type', 8); // post | reply
                $t->unsignedBigInteger('subject_id');
                $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $t->string('spot', 16)->default(''); // '' for the whole post; the words it's on otherwise
                $t->string('kind', 16);
                $t->boolean('big')->default(false);
                $t->string('words', 400)->nullable();
                $t->unsignedSmallInteger('nth')->default(0); // which time those words appear in the text
                $t->timestamp('created_at')->nullable();
                $t->unique(['subject_type', 'subject_id', 'user_id', 'spot']);
                $t->index(['user_id', 'big', 'created_at']); // today's big one, and a member's own export
            });
        }
        foreach (['posts', 'replies'] as $table) {
            if (! Schema::hasColumn($table, 'reaction_counts')) {
                Schema::table($table, fn (Blueprint $t) => $t->text('reaction_counts')->nullable());
            }
        }
        if (! Schema::hasColumn('member_notifications', 'detail')) {
            Schema::table('member_notifications', fn (Blueprint $t) => $t->string('detail', 24)->nullable()); // which reaction
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('reactions');
        foreach (['posts' => 'reaction_counts', 'replies' => 'reaction_counts', 'member_notifications' => 'detail'] as $table => $column) {
            if (Schema::hasColumn($table, $column)) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn($column));
            }
        }
    }
};
