<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a resume says that a professional profile couldn't hold: a date of which only the year is known, and a skill
 * without a level. And what a member chose for the resume they make. A run that was cut off can start over.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['starts_year_only', 'ends_year_only'] as $column) {
            if (! Schema::hasColumn('dossier_entries', $column)) {
                Schema::table('dossier_entries', fn (Blueprint $t) => $t->boolean($column)->default(false));
            }
        }
        Schema::table('dossier_skills', fn (Blueprint $t) => $t->unsignedTinyInteger('level')->nullable()->default(null)->change());
        if (! Schema::hasColumn('dossiers', 'resume')) {
            Schema::table('dossiers', fn (Blueprint $t) => $t->json('resume')->nullable());
        }

        // Whoever may change their own profile may use it, and whoever never may, never may this either.
        $rows = DB::table('role_permissions')->where(['permission' => 'profile.edit', 'scope' => ''])->get(['role_id', 'scope', 'scope_id', 'effect'])
            ->map(fn (object $r) => ['permission' => 'resume.use'] + (array) $r)->all();
        DB::table('role_permissions')->insertOrIgnore($rows);
    }

    public function down(): void
    {
        DB::table('role_permissions')->where('permission', 'resume.use')->delete();
        Schema::table('dossiers', fn (Blueprint $t) => $t->dropColumn('resume'));
        DB::table('dossier_skills')->whereNull('level')->update(['level' => 50]);
        Schema::table('dossier_skills', fn (Blueprint $t) => $t->unsignedTinyInteger('level')->default(50)->nullable(false)->change());
        Schema::table('dossier_entries', fn (Blueprint $t) => $t->dropColumn(['starts_year_only', 'ends_year_only']));
    }
};
