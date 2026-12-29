<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Inviting people into groups: by name, and one link a group. */
return new class extends Migration
{
    public $withinTransaction = false; // each part by itself, so one that was cut off goes on where it stopped

    public function up(): void
    {
        if (! Schema::hasTable('group_invites')) {
            Schema::create('group_invites', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('group_id');
                $t->foreignId('user_id')->nullable(); // who's invited; null: this row is the group's link
                $t->unsignedBigInteger('invited_by')->nullable();
                $t->string('note', 200)->nullable();
                $t->unsignedBigInteger('link_id')->nullable(); // they signed up with this link
                $t->char('code_hash', 64)->nullable(); // a link is found by this
                $t->text('code')->nullable(); // and shown again from here: encrypted with the site's key
                $t->unsignedInteger('uses')->default(0);
                $t->unsignedInteger('max_uses')->nullable();
                $t->dateTime('ends_at')->useCurrent();
                $t->string('answer', 10)->nullable(); // no | never
                $t->unsignedTinyInteger('noes')->default(0);
                $t->timestamp('answered_at')->nullable();
                $t->timestamps();
            });
        }
        foreach ([[['group_id', 'user_id'], 'unique'], [['code_hash'], 'unique'], [['user_id'], 'index'], [['ends_at'], 'index']] as [$columns, $type]) {
            if (! Schema::hasIndex('group_invites', $columns, $type === 'unique' ? 'unique' : null)) {
                Schema::table('group_invites', fn (Blueprint $t) => $t->{$type}($columns));
            }
        }
        if (Schema::getForeignKeys('group_invites') === []) {
            Schema::table('group_invites', fn (Blueprint $t) => $t->foreign('group_id')->references('id')->on('groups')->cascadeOnDelete());
        }
        if (count(Schema::getForeignKeys('group_invites')) < 2) {
            Schema::table('group_invites', fn (Blueprint $t) => $t->foreign('user_id')->references('id')->on('users')->cascadeOnDelete());
        }
        if (! Schema::hasColumn('groups', 'members_invite')) {
            Schema::table('groups', fn (Blueprint $t) => $t->boolean('members_invite')->default(false));
        }
        if (! Schema::hasColumn('group_members', 'invited_by')) {
            Schema::table('group_members', fn (Blueprint $t) => $t->unsignedBigInteger('invited_by')->nullable());
        }
        if (! Schema::hasColumn('group_members', 'by_link')) {
            Schema::table('group_members', fn (Blueprint $t) => $t->boolean('by_link')->default(false));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('group_invites');
        Schema::table('groups', fn (Blueprint $t) => $t->dropColumn('members_invite'));
        Schema::table('group_members', fn (Blueprint $t) => $t->dropColumn(['invited_by', 'by_link']));
    }
};
