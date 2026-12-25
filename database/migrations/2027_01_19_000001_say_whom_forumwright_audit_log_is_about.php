<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Each line of the log keeps whom it's about and its area, with the indexes its page needs. Old lines get theirs from
 * the cron, a batch at a time (Audit\OldLines): nobody waits for that during an update.
 *
 * Every step looks whether it's done, so a run that was cut off is finished by running it again.
 */
return new class extends Migration
{
    /** MariaDB can't take a change to a table back anyway, and PostgreSQL would lose every finished step. */
    public $withinTransaction = false;

    private const INDEXES = [['area', 'id'], ['about_id', 'id'], ['created_at']];

    public function up(): void
    {
        if (! Schema::hasColumn('audit_log', 'area')) {
            Schema::table('audit_log', fn (Blueprint $t) => $t->string('area', 12)->nullable()); // null: a line from before, not looked at yet
        }
        if (! Schema::hasColumn('audit_log', 'about_id')) {
            Schema::table('audit_log', fn (Blueprint $t) => $t->unsignedBigInteger('about_id')->nullable());
        }
        foreach (self::INDEXES as $columns) {
            if (! Schema::hasIndex('audit_log', $columns)) {
                Schema::table('audit_log', fn (Blueprint $t) => $t->index($columns));
            }
        }
    }

    public function down(): void
    {
        foreach (array_reverse(self::INDEXES) as $columns) {
            if (Schema::hasIndex('audit_log', $columns)) {
                Schema::table('audit_log', fn (Blueprint $t) => $t->dropIndex($columns));
            }
        }
        foreach (['area', 'about_id'] as $column) {
            if (Schema::hasColumn('audit_log', $column)) {
                Schema::table('audit_log', fn (Blueprint $t) => $t->dropColumn($column));
            }
        }
    }
};
