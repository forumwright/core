<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('groups', 'deleting_at')) {
            Schema::table('groups', fn (Blueprint $t) => $t->dateTime('deleting_at')->nullable());
        }
        if (! Schema::hasIndex('groups', ['deleting_at'])) {
            Schema::table('groups', fn (Blueprint $t) => $t->index('deleting_at')); // asked for on every page of a moderator
        }
        if (! Schema::hasTable('gone_groups')) {
            Schema::create('gone_groups', function (Blueprint $t): void {
                $t->id();
                $t->unsignedBigInteger('group_id'); // its number, for other servers that still ask for it
                $t->char('address', 64); // a fingerprint of its address, not to be read back
                $t->boolean('was_public'); // an old link to a private one says nothing
                $t->dateTime('created_at')->useCurrent();
            });
        }
        foreach (['group_id', 'address'] as $column) {
            if (! Schema::hasIndex('gone_groups', [$column])) {
                Schema::table('gone_groups', fn (Blueprint $t) => $t->index($column));
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('gone_groups');
        if (Schema::hasIndex('groups', ['deleting_at'])) {
            Schema::table('groups', fn (Blueprint $t) => $t->dropIndex(['deleting_at']));
        }
        if (Schema::hasColumn('groups', 'deleting_at')) {
            Schema::table('groups', fn (Blueprint $t) => $t->dropColumn('deleting_at'));
        }
    }
};
