<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What's new and not emailed yet, by member (Console\SendDigests): asked every five minutes, and few rows of a big table. */
return new class extends Migration
{
    public $withinTransaction = false;

    private const COLUMNS = ['emailed_at', 'read_at', 'updated_at', 'user_id', 'created_at'];

    public function up(): void
    {
        if (! Schema::hasIndex('member_notifications', self::COLUMNS)) {
            Schema::table('member_notifications', fn (Blueprint $t) => $t->index(self::COLUMNS, $this->name()));
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('member_notifications', $this->name())) {
            Schema::table('member_notifications', fn (Blueprint $t) => $t->dropIndex($this->name()));
        }
    }

    /** With the prefix, as Laravel would: its own name is too long for MySQL. */
    private function name(): string
    {
        return DB::connection()->getTablePrefix().'member_notifications_to_email_index';
    }
};
