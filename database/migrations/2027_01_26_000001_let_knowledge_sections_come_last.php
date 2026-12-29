<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A section can come last in search, unless someone uses one of its words, or the AI helper is asked in one of its tags. */
return new class extends Migration
{
    /** MariaDB and MySQL can't take a column back, so a host that stops this halfway has some of them: each is looked for first. */
    public $withinTransaction = false;

    public function up(): void
    {
        $columns = [
            'comes_last' => fn (Blueprint $table) => $table->boolean('comes_last')->default(false),
            'lift_words' => fn (Blueprint $table) => $table->text('lift_words')->nullable(),
            'counts_in' => fn (Blueprint $table) => $table->text('counts_in')->nullable(),
        ];
        foreach ($columns as $column => $add) {
            if (! Schema::hasColumn('kb_sections', $column)) {
                Schema::table('kb_sections', $add);
            }
        }
    }

    public function down(): void
    {
        foreach (['comes_last', 'lift_words', 'counts_in'] as $column) {
            if (Schema::hasColumn('kb_sections', $column)) {
                Schema::table('kb_sections', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
};
