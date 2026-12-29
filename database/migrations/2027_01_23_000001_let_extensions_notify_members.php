<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notifications from extensions: room for "yourname-badges.earned" and what it's about, a key that keeps alike unread ones in
 * one row also when two are told at the same moment, and until when one may be sent. Each step looks first, so it can be
 * run again after it was cut off halfway.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        // 63 characters: one more, and MariaDB writes the whole table again instead of only noting it.
        Schema::table('member_notifications', fn (Blueprint $t) => $t->string('kind', 63)->change());
        Schema::table('member_notifications', fn (Blueprint $t) => $t->string('detail', 63)->nullable()->change());
        if (! Schema::hasColumn('member_notifications', 'fold')) {
            Schema::table('member_notifications', fn (Blueprint $t) => $t->string('fold', 40)->nullable());
        }
        if (! Schema::hasIndex('member_notifications', ['fold'], 'unique')) {
            Schema::table('member_notifications', fn (Blueprint $t) => $t->unique('fold'));
        }
        if (! Schema::hasColumn('member_notifications', 'until')) {
            Schema::table('member_notifications', fn (Blueprint $t) => $t->timestamp('until')->nullable());
        }
    }

    /** The two wider columns stay: Forumwright Pro needs the room as well. */
    public function down(): void
    {
        if (Schema::hasIndex('member_notifications', ['fold'], 'unique')) {
            Schema::table('member_notifications', fn (Blueprint $t) => $t->dropUnique(['fold']));
        }
        foreach (['fold', 'until'] as $column) {
            if (Schema::hasColumn('member_notifications', $column)) {
                Schema::table('member_notifications', fn (Blueprint $t) => $t->dropColumn($column));
            }
        }
    }
};
