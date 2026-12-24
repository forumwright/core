<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** "Start groups": Admins, Moderators and Regulars to begin with. Owners change it under Roles. */
return new class extends Migration
{
    public function up(): void
    {
        $rows = [];
        foreach (['admin', 'moderator', 'regular'] as $key) {
            $id = DB::table('roles')->where('key', $key)->value('id');
            if ($id !== null) {
                $rows[] = ['role_id' => $id, 'permission' => 'group.create', 'scope' => '', 'scope_id' => 0, 'effect' => 'allow'];
            }
        }
        DB::table('role_permissions')->insertOrIgnore($rows);
    }

    public function down(): void
    {
        DB::table('role_permissions')->where('permission', 'group.create')->delete();
    }
};
