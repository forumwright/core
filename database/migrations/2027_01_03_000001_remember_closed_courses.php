<?php

use Forumwright\Models\Course;
use Forumwright\Settings\Settings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Courses unpublished before this update: their students get the Courses link in the header too. */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('courses')->where('status', '!=', Course::PUBLISHED)->whereNotNull('published_at')->where('students_count', '>', 0)->exists()) {
            app(Settings::class)->set('courses.any_closed', true);
        }
    }

    public function down(): void
    {
        app(Settings::class)->forget('courses.any_closed');
    }
};
