<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pages people build: the home page (free) and any other (Pro). A page keeps its draft and what's live apart, and the
 * live one already drawn. Nothing writes to our tables before the update is through, so a run that was cut off starts over:
 * they're dropped and made again, whatever index or key was missing. Only ours: "pages" is a common name, and on cheap
 * hosting another program may live in the same database.
 */
return new class extends Migration
{
    /** In the order they can go in. A table is made with all its columns or not at all, so these say whose it is. */
    private const OURS = ['page_pictures' => ['page_id', 'widths', 'ext'], 'page_versions' => ['page_id', 'live', 'draft'], 'pages' => ['drawn', 'rev', 'preview_key']];

    public function up(): void
    {
        foreach (self::OURS as $table => $columns) { // all of them, before anything goes
            if (Schema::hasTable($table) && ! Schema::hasColumns($table, $columns)) {
                throw new RuntimeException('The table "'.DB::getTablePrefix().$table.'" in this database belongs to another program, and Forumwright needs one with that name. '
                    .'Nothing in it was changed. Move one of the two programs to a database of its own, then update again.');
            }
        }
        foreach (array_keys(self::OURS) as $table) {
            Schema::dropIfExists($table);
        }
        Schema::create('pages', function (Blueprint $t) {
            $t->id();
            $t->string('kind', 8)->default('page'); // home | page
            $t->string('slug', 80)->nullable()->unique(); // null: the home page
            $t->string('title', 120);
            $t->longText('blocks'); // the draft
            $t->text('look')->nullable();
            $t->longText('live')->nullable(); // what was published: blocks and look
            $t->longText('drawn')->nullable(); // the same, as HTML, with gaps for the parts that fill themselves in
            $t->text('pictures')->nullable(); // ids of the pictures the draft and the live page use
            $t->unsignedInteger('rev')->default(0); // goes up with every save of the draft
            $t->unsignedInteger('version')->default(0); // goes up with every publish
            $t->string('audience', 8)->default('everyone'); // everyone | members | group
            $t->foreignId('group_id')->nullable()->constrained('groups')->nullOnDelete();
            $t->string('menu_name', 40)->nullable(); // in the menu under this name; null: not in it
            $t->string('search_title', 120)->nullable();
            $t->string('description', 200)->nullable();
            $t->boolean('noindex')->default(false);
            $t->unsignedBigInteger('share_picture')->nullable();
            $t->string('preview_key', 24)->nullable(); // part of every preview link: a new one turns the old links off
            $t->timestamp('published_at')->nullable(); // live since; null: a draft
            $t->timestamp('publish_at')->nullable();
            $t->text('waiting')->nullable(); // what was chosen for then: name, address, who may open it... Until then the columns say what's live
            $t->timestamp('unpublish_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('editing_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('editing_key', 24)->nullable();
            $t->timestamp('editing_at')->nullable();
            $t->timestamps();
        });
        Schema::create('page_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('page_id')->constrained('pages')->cascadeOnDelete();
            $t->longText('live');
            $t->text('pictures')->nullable();
            $t->boolean('draft')->default(false); // never published: a draft that made room for an earlier version
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('created_at')->nullable();
        });
        Schema::create('page_pictures', function (Blueprint $t) {
            $t->id();
            $t->foreignId('page_id')->nullable()->constrained('pages')->nullOnDelete();
            $t->string('path', 80); // pages/{random}: the widths and the extension follow it
            $t->string('ext', 4);
            $t->string('widths', 40); // "640,1280,2000"
            $t->unsignedSmallInteger('width');
            $t->unsignedSmallInteger('height');
            $t->timestamp('created_at')->nullable();
        });

        $admin = DB::table('roles')->where('key', 'admin')->value('id');
        if ($admin !== null) {
            DB::table('role_permissions')->insertOrIgnore(['role_id' => $admin, 'permission' => 'pages.manage', 'scope' => '', 'scope_id' => 0, 'effect' => 'allow']);
        }
    }

    public function down(): void
    {
        DB::table('role_permissions')->where('permission', 'pages.manage')->delete();
        DB::table('settings')->whereIn('key', ['pages.index', 'pages.epoch', 'pages.trouble', 'pages.before', 'site.home_members'])->delete();
        Schema::dropIfExists('page_pictures');
        Schema::dropIfExists('page_versions');
        Schema::dropIfExists('pages');
    }
};
