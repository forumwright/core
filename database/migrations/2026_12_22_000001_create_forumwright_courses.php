<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Courses: course → modules → lessons, with files, enrolments and per-lesson progress. Each course has a hidden
 * private group of its own (groups.course_id): enrolment is membership, instructors are its moderators, and each
 * lesson's questions are a thread in it, so moderation, mentions, best answers and notifications all carry over.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('courses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_id')->nullable()->constrained('groups')->nullOnDelete();
            $table->string('slug', 80)->unique();
            $table->string('title', 120);
            $table->string('pitch', 300)->nullable();
            $table->longText('description')->nullable();
            $table->json('outcomes')->nullable();
            $table->string('cover_path')->nullable();
            $table->string('color', 7)->default('#2b59c3');
            $table->string('status', 12)->default('draft'); // draft | published | archived
            $table->string('access', 8)->default('open'); // open | group | paid
            $table->foreignId('access_group_id')->nullable()->constrained('groups')->nullOnDelete();
            $table->unsignedInteger('price_amount')->nullable(); // Pro: smallest unit of the currency
            $table->string('price_currency', 3)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('lessons_count')->default(0);
            $table->unsignedInteger('minutes_total')->default(0);
            $table->unsignedInteger('students_count')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'published_at']);
        });

        Schema::table('groups', function (Blueprint $table) {
            // Set on a course's own hidden group: such groups never show in lists, the feed or search.
            $table->unsignedBigInteger('course_id')->nullable()->index();
        });

        Schema::create('course_modules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $table->string('title', 120);
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('unlock', 8)->default('now'); // now | date | days | after
            $table->timestamp('unlock_at')->nullable();
            $table->unsignedSmallInteger('unlock_days')->nullable();
            $table->timestamps();
            $table->index(['course_id', 'position']);
        });

        Schema::create('course_lessons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $table->foreignId('module_id')->constrained('course_modules')->cascadeOnDelete();
            $table->string('title', 160);
            $table->unsignedSmallInteger('position')->default(0);
            $table->longText('body')->nullable();
            $table->string('video_kind', 8)->default('none'); // none | embed | upload
            $table->string('video_url', 500)->nullable();
            $table->string('video_path')->nullable();
            $table->unsignedInteger('video_seconds')->nullable();
            $table->unsignedSmallInteger('minutes')->default(0);
            $table->boolean('preview')->default(false);
            $table->boolean('required')->default(true);
            $table->string('status', 12)->default('published'); // draft | published
            $table->foreignId('post_id')->nullable()->constrained('posts')->nullOnDelete();
            $table->timestamps();
            $table->index(['module_id', 'position']);
            $table->index(['course_id', 'status']);
        });

        Schema::create('course_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lesson_id')->constrained('course_lessons')->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('path');
            $table->unsignedBigInteger('size')->default(0);
            $table->string('mime', 120)->nullable();
            $table->unsignedInteger('downloads')->default(0);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('course_enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('source', 10)->default('open'); // open | group | purchase | import | owner
            $table->timestamp('enrolled_at');
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('last_lesson_id')->nullable()->constrained('course_lessons')->nullOnDelete();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('ended_at')->nullable(); // a refund or removal: access stops, progress stays
            $table->unique(['course_id', 'user_id']);
            $table->index(['user_id', 'last_seen_at']);
        });

        Schema::create('course_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $table->foreignId('lesson_id')->constrained('course_lessons')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->unsignedInteger('watched_seconds')->default(0);
            $table->timestamp('updated_at')->nullable();
            $table->unique(['lesson_id', 'user_id']);
            $table->index(['course_id', 'user_id']);
        });

        // "Create courses": Admins and Moderators to begin with. Owners change it under Roles.
        $rows = [];
        foreach (['admin', 'moderator'] as $key) {
            $id = DB::table('roles')->where('key', $key)->value('id');
            if ($id !== null) {
                $rows[] = ['role_id' => $id, 'permission' => 'course.create', 'scope' => '', 'scope_id' => 0, 'effect' => 'allow'];
            }
        }
        DB::table('role_permissions')->insertOrIgnore($rows);
    }

    public function down(): void
    {
        DB::table('role_permissions')->where('permission', 'course.create')->delete();
        Schema::dropIfExists('course_progress');
        Schema::dropIfExists('course_enrollments');
        Schema::dropIfExists('course_files');
        Schema::dropIfExists('course_lessons');
        Schema::dropIfExists('course_modules');
        Schema::table('groups', function (Blueprint $table) {
            $table->dropIndex(['course_id']);
            $table->dropColumn('course_id');
        });
        Schema::dropIfExists('courses');
    }
};
