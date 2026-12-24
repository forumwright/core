<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Connections: two-way relationships between members, each with a label (Friend, Colleague, Manager…), beside
 * the one-way follows. A label is asked and accepted, set by admins between two members, or set by admins on one
 * member (a department). Plus who may see a member online, now everyone, their connections or nobody.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('connection_labels', function (Blueprint $table) {
            $table->id();
            $table->string('key', 40)->unique();
            $table->string('name', 40);
            $table->string('plural', 40);
            $table->string('reverse_name', 40)->nullable(); // a label that reads differently from the other side: Manager / Direct report
            $table->string('color', 7)->default('#2b59c3');
            $table->string('icon', 20)->default('heart');
            $table->string('kind', 10)->default('ask'); // ask | admin | member
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete(); // always the lower id of the pair
            $table->foreignId('other_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('label_id')->constrained('connection_labels')->cascadeOnDelete();
            $table->string('status', 10)->default('pending'); // pending | accepted
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('subject_id')->nullable()->constrained('users')->nullOnDelete(); // who the label names (the Manager)
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'other_id']);
            $table->index(['other_id', 'status']);
            $table->index(['user_id', 'status']);
        });

        Schema::create('member_labels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('label_id')->constrained('connection_labels')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'label_id']);
            $table->index('label_id');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('online_to', 12)->default('everyone'); // everyone | connections | nobody
        });
        Schema::table('users', function (Blueprint $table) {
            $table->string('messages_from', 12)->default('everyone')->change(); // room for "connections"
        });
        DB::table('users')->where('show_online', false)->update(['online_to' => 'nobody']);

        $now = now();
        DB::table('connection_labels')->insert(['key' => 'friend', 'name' => 'Friend', 'plural' => 'Friends', 'color' => '#16a34a', 'icon' => 'heart',
            'kind' => 'ask', 'position' => 0, 'created_at' => $now, 'updated_at' => $now]);

        // Whoever may follow members may connect with them, to start with.
        $rows = DB::table('role_permissions')->where('permission', 'member.follow')->get(['role_id', 'scope', 'scope_id', 'effect'])
            ->map(fn ($r) => ['role_id' => $r->role_id, 'permission' => 'member.connect', 'scope' => $r->scope, 'scope_id' => $r->scope_id, 'effect' => $r->effect])->all();
        DB::table('role_permissions')->insertOrIgnore($rows);
    }

    public function down(): void
    {
        DB::table('role_permissions')->where('permission', 'member.connect')->delete();
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('online_to');
        });
        Schema::dropIfExists('member_labels');
        Schema::dropIfExists('connections');
        Schema::dropIfExists('connection_labels');
    }
};
