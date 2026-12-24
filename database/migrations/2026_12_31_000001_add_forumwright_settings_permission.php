<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * "Change the site's settings" came with opening the admin. Now it's its own: Admins keep it, other roles get it under Roles.
 * "Report posts to moderators" wasn't asked for anywhere, so new members could. Now it counts, and they still can.
 */
return new class extends Migration
{
    public function up(): void
    {
        $admin = DB::table('roles')->where('key', 'admin')->value('id');
        $opens = ['role_id' => $admin, 'permission' => 'admin.access', 'scope' => '', 'scope_id' => 0, 'effect' => 'allow'];
        if ($admin !== null && DB::table('role_permissions')->where($opens)->exists()) {
            DB::table('role_permissions')->insertOrIgnore(['permission' => 'settings.manage'] + $opens);
        }
        $new = DB::table('roles')->where('key', 'new')->value('id');
        if ($new !== null && ! DB::table('role_permissions')->where(['role_id' => $new, 'permission' => 'post.report', 'scope' => ''])->exists()) {
            DB::table('role_permissions')->insert(['role_id' => $new, 'permission' => 'post.report', 'scope' => '', 'scope_id' => 0, 'effect' => 'allow']);
        }
    }

    public function down(): void
    {
        DB::table('role_permissions')->where('permission', 'settings.manage')->delete();
    }
};
