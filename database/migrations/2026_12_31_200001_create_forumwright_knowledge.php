<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The knowledge base: sections (one level deep), articles with one saved draft beside the published text, a version for
 * every publish, "Was this helpful?", and which posts an article's words came from. Each step looks whether it's done,
 * so a run that was cut off is finished by running it again.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        if (! Schema::hasTable('kb_sections')) {
            Schema::create('kb_sections', function (Blueprint $t) {
                $t->id();
                $t->foreignId('parent_id')->nullable()->constrained('kb_sections')->nullOnDelete();
                $t->string('slug', 80)->unique();
                $t->string('name', 80);
                $t->string('description', 200)->nullable();
                $t->string('icon', 16)->default('book');
                $t->string('color', 7)->default('#2b59c3');
                $t->unsignedSmallInteger('position')->default(0);
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('kb_articles')) {
            Schema::create('kb_articles', function (Blueprint $t) {
                $t->id();
                $t->foreignId('section_id')->constrained('kb_sections')->restrictOnDelete();
                $t->unsignedSmallInteger('position')->default(0);
                $t->string('title', 160)->default('');
                $t->string('summary', 300)->nullable();
                $t->longText('body')->nullable();
                $t->longText('shown')->nullable(); // the body with colors in its code, made when it's published
                $t->char('shown_of', 40)->nullable(); // which body and colors that copy was made from: any other, and it isn't used
                $t->unsignedSmallInteger('minutes')->nullable();
                $t->string('needs', 160)->nullable();
                $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete(); // who looks after it
                $t->longText('draft')->nullable(); // what isn't published yet: title, summary, body, section, minutes, needs
                $t->unsignedInteger('draft_rev')->default(0); // goes up with every save, so two writers notice each other
                $t->foreignId('draft_by')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamp('draft_at')->nullable();
                $t->timestamp('published_at')->nullable();
                $t->timestamp('changed_at')->nullable(); // when readers last got new text
                $t->string('checked_version', 40)->nullable();
                $t->unsignedInteger('helpful_yes')->default(0);
                $t->unsignedInteger('helpful_no')->default(0);
                $t->string('attention', 16)->nullable(); // source: a post it came from was taken down | erased: its author asked for their words to go
                $t->timestamp('withheld_at')->nullable(); // out of view until an editor has looked
                $t->timestamps();
                $t->index(['section_id', 'published_at', 'position']);
                $t->index('changed_at');
                $t->index('attention');
            });
        }
        if (! Schema::hasTable('kb_versions')) {
            Schema::create('kb_versions', function (Blueprint $t) {
                $t->id();
                $t->foreignId('article_id')->constrained('kb_articles')->cascadeOnDelete();
                $t->unsignedInteger('number');
                $t->foreignId('section_id')->nullable()->constrained('kb_sections')->nullOnDelete(); // where it was: who may read it
                $t->string('title', 160);
                $t->string('summary', 300)->nullable();
                $t->longText('body')->nullable();
                $t->unsignedSmallInteger('minutes')->nullable();
                $t->string('needs', 160)->nullable();
                $t->string('checked_version', 40)->nullable();
                $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamp('created_at')->nullable();
                $t->unique(['article_id', 'number']);
            });
        }
        if (! Schema::hasTable('kb_feedback')) {
            Schema::create('kb_feedback', function (Blueprint $t) {
                $t->id();
                $t->foreignId('article_id')->constrained('kb_articles')->cascadeOnDelete();
                $t->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete(); // a guest's: only when they wrote a reason
                $t->boolean('helpful');
                $t->string('reason', 1000)->nullable();
                $t->timestamp('created_at')->nullable();
                $t->unique(['article_id', 'user_id']);
            });
        }
        if (! Schema::hasTable('kb_sources')) {
            Schema::create('kb_sources', function (Blueprint $t) {
                $t->id();
                $t->foreignId('article_id')->constrained('kb_articles')->cascadeOnDelete();
                $t->string('source_type', 8); // post | reply
                $t->unsignedBigInteger('source_id');
                $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete(); // who wrote those words
                $t->timestamp('gone_at')->nullable(); // taken down, and the article's editor has been told
                $t->unique(['article_id', 'source_type', 'source_id']);
                $t->index(['source_type', 'source_id']);
            });
        }
        if (! Schema::hasColumn('inline_images', 'article_id')) {
            // An article that's deleted leaves its pictures without a place, and the daily clean-up takes those, files and all.
            Schema::table('inline_images', fn (Blueprint $t) => $t->foreignId('article_id')->nullable()->constrained('kb_articles')->nullOnDelete());
        }
        if (! Schema::hasColumn('inline_images', 'copy_of')) {
            // An article's own copy of a picture from somewhere else, so saving again doesn't copy it again.
            Schema::table('inline_images', fn (Blueprint $t) => $t->unsignedBigInteger('copy_of')->nullable());
        }

        // Admins to begin with (owners can do everything). Owners change it under Roles.
        $admin = DB::table('roles')->where('key', 'admin')->value('id');
        if ($admin !== null) {
            DB::table('role_permissions')->insertOrIgnore(array_map(
                fn (string $p) => ['role_id' => $admin, 'permission' => $p, 'scope' => '', 'scope_id' => 0, 'effect' => 'allow'],
                ['kb.write', 'kb.manage'],
            ));
        }
    }

    public function down(): void
    {
        DB::table('role_permissions')->whereIn('permission', ['kb.write', 'kb.manage'])->orWhere('scope', 'kb_section')->delete();
        if (Schema::hasColumn('inline_images', 'article_id')) {
            Schema::table('inline_images', fn (Blueprint $t) => $t->dropConstrainedForeignId('article_id'));
        }
        if (Schema::hasColumn('inline_images', 'copy_of')) {
            Schema::table('inline_images', fn (Blueprint $t) => $t->dropColumn('copy_of'));
        }
        foreach (['kb_sources', 'kb_feedback', 'kb_versions', 'kb_articles', 'kb_sections'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
