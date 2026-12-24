<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Roles (ordered: lower position = higher rank), who has them, and what each allows.
 *
 * role_permissions.effect:
 *   allow  – site-wide or in one place ("Allow" / "Allow here")
 *   never  – site-wide only; beats every allow anywhere
 *   block  – in one place only; an allow here from any of the member's roles beats it
 * No row = "Not set". scope '' + scope_id 0 = everywhere (no nullable columns in the unique key).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('key', 40)->nullable()->unique(); // core roles: owner, admin, moderator, regular, member, new, pending, guest
            $table->string('name', 60);
            $table->string('color', 7)->default('#2b59c3');
            $table->string('description', 255)->nullable();
            $table->unsignedInteger('position')->default(100);
            $table->boolean('grants_all')->default(false); // Owner only
            // How the role is given: null = by hand; 'trust' = by trust level range; 'pending' = while awaiting approval; 'guest' = not signed in.
            $table->string('auto', 20)->nullable();
            $table->unsignedTinyInteger('trust_min')->nullable();
            $table->unsignedTinyInteger('trust_max')->nullable();
            $table->boolean('show_on_profile')->default(true);
            $table->timestamps();
            $table->index('position');
        });

        Schema::create('role_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('expires_at')->nullable();
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->unique(['user_id', 'role_id']);
            $table->index(['role_id', 'id']);
        });

        Schema::create('role_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->string('permission', 80);
            $table->string('scope', 40)->default('');
            $table->unsignedBigInteger('scope_id')->default(0);
            $table->string('effect', 8);
            $table->unique(['role_id', 'permission', 'scope', 'scope_id']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->unsignedTinyInteger('trust_level')->default(0);
            $table->boolean('trust_locked')->default(false);
            $table->timestamp('awaiting_approval_at')->nullable();
            $table->dropColumn('is_admin');
        });

        $this->seed();
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['trust_level', 'trust_locked', 'awaiting_approval_at']);
            $table->boolean('is_admin')->default(false);
        });
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('role_user');
        Schema::dropIfExists('roles');
    }

    /** The starting roles and what they allow, as on the design canvas. Owners change all of it later. */
    private function seed(): void
    {
        $now = now();
        $roles = [
            ['owner', 'Owner', '#d97706', 'Everything, and the only role that can change Admins.', 0, true, null, null, null],
            ['admin', 'Admin', '#e5484d', 'Runs the site: settings, roles, extensions.', 10, false, null, null, null],
            ['moderator', 'Moderator', '#7c3aed', 'Keeps conversations healthy across every group.', 20, false, null, null, null],
            ['regular', 'Regular', '#0e9f6e', 'Members who have been around and posted well.', 30, false, 'trust', 2, null],
            ['member', 'Member', '#2b59c3', 'Everyone past their first day.', 40, false, 'trust', 1, null],
            ['new', 'New', '#0284c7', 'First day: can talk, can’t post links yet.', 50, false, 'trust', 0, 0],
            ['pending', 'Needs approval', '#d97706', 'Held until a moderator approves them.', 60, false, 'pending', null, null],
            ['guest', 'Guests', '#8a96ab', 'What anyone can see without an account.', 70, false, 'guest', null, null],
        ];
        $ids = [];
        foreach ($roles as [$key, $name, $color, $desc, $pos, $all, $auto, $min, $max]) {
            $ids[$key] = DB::table('roles')->insertGetId([
                'key' => $key, 'name' => $name, 'color' => $color, 'description' => $desc, 'position' => $pos,
                'grants_all' => $all, 'auto' => $auto, 'trust_min' => $min, 'trust_max' => $max,
                'show_on_profile' => ! in_array($key, ['guest', 'pending', 'new', 'member'], true),
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }
        $member = ['forum.view', 'post.create', 'post.links', 'upload.create', 'message.send', 'post.edit_own', 'post.report', 'profile.edit', 'member.follow'];
        $grants = [
            'admin' => [...$member, 'moderate.posts', 'moderate.members', 'roles.manage', 'admin.access'],
            'moderator' => [...$member, 'moderate.posts', 'moderate.members'],
            'regular' => $member,
            'member' => $member,
            'new' => ['forum.view', 'post.create', 'post.edit_own', 'profile.edit', 'member.follow'],
            'guest' => ['forum.view'],
        ];
        $rows = [];
        foreach ($grants as $key => $perms) {
            foreach ($perms as $perm) {
                $rows[] = ['role_id' => $ids[$key], 'permission' => $perm, 'scope' => '', 'scope_id' => 0, 'effect' => 'allow'];
            }
        }
        foreach (['post.links', 'upload.create', 'message.send'] as $perm) {
            $rows[] = ['role_id' => $ids['new'], 'permission' => $perm, 'scope' => '', 'scope_id' => 0, 'effect' => 'never'];
        }
        foreach (['post.create', 'post.links', 'upload.create', 'message.send', 'member.follow'] as $perm) {
            $rows[] = ['role_id' => $ids['pending'], 'permission' => $perm, 'scope' => '', 'scope_id' => 0, 'effect' => 'never'];
        }
        DB::table('role_permissions')->insert($rows);
    }
};
