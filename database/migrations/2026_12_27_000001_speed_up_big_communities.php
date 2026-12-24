<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lists that read only the rows they show, on a community of any size: each post keeps its own main tag and whether
 * it's pinned, so a list walks one index instead of sorting every discussion. tests/load/pages.php holds the limits.
 *
 * It can take minutes on a big community, and MariaDB can't undo half of it: each step looks whether it's done, so a
 * run that was cut off is finished by running it again.
 */
return new class extends Migration
{
    /** MariaDB can't take a change to a table back anyway, and PostgreSQL would lose every finished step. */
    public $withinTransaction = false;

    private const INDEXES = [
        'posts' => [
            ['main_tag_id', 'hidden_at', 'score', 'group_id'], // similar discussions, and counting them by tag
            ['group_id', 'hidden_at', 'pinned', 'last_reply_at'], // the discussions list
            ['hidden_at', 'hot_rank', 'group_id', 'main_tag_id'], // the feed, and counting it
            ['hidden_reason', 'hidden_at'], // waiting for a moderator
            ['user_id', 'group_id'], // which groups someone posted in
        ],
        'replies' => [
            ['created_at'], // live now, today and this week
            ['user_id', 'created_at'], // a member's activity
            ['hidden_reason', 'hidden_at'],
        ],
    ];

    public function up(): void
    {
        if (! Schema::hasColumn('posts', 'main_tag_id')) {
            Schema::table('posts', fn (Blueprint $t) => $t->unsignedBigInteger('main_tag_id')->nullable());
        }
        if (! Schema::hasColumn('posts', 'pinned')) {
            Schema::table('posts', fn (Blueprint $t) => $t->boolean('pinned')->default(false));
        }
        $this->fill();
        foreach (self::INDEXES as $table => $indexes) {
            foreach ($indexes as $columns) {
                if (! Schema::hasIndex($table, $columns)) {
                    Schema::table($table, fn (Blueprint $t) => $t->index($columns));
                }
            }
        }
        if (! $this->hasForeign()) {
            Schema::table('posts', fn (Blueprint $t) => $t->foreign('main_tag_id')->references('id')->on('tags')->nullOnDelete());
        }
    }

    /** Main tags and pins, a few thousand posts at a time: no lock on the whole table, and nothing lost when it's cut off. */
    private function fill(): void
    {
        $p = DB::getTablePrefix();
        $max = (int) DB::table('posts')->max('id');
        for ($from = 0; $from < $max; $from += 5000) {
            $range = [$from + 1, $from + 5000];
            DB::update("update {$p}posts set main_tag_id = (select min(tag_id) from {$p}post_tag where {$p}post_tag.post_id = {$p}posts.id and is_primary = ?) where group_id is null and main_tag_id is null and id between ? and ?", [true, ...$range]);
            DB::table('posts')->whereBetween('id', $range)->whereNotNull('pinned_at')->where('pinned', false)->update(['pinned' => true]);
        }
    }

    private function hasForeign(): bool
    {
        return collect(Schema::getForeignKeys('posts'))->contains(fn (array $f) => $f['columns'] === ['main_tag_id']);
    }

    public function down(): void
    {
        if ($this->hasForeign()) {
            Schema::table('posts', fn (Blueprint $t) => $t->dropForeign(['main_tag_id']));
        }
        foreach (array_reverse(self::INDEXES) as $table => $indexes) {
            foreach (array_reverse($indexes) as $columns) {
                if (Schema::hasIndex($table, $columns)) {
                    Schema::table($table, fn (Blueprint $t) => $t->dropIndex($columns));
                }
            }
        }
        foreach (['main_tag_id', 'pinned'] as $column) {
            if (Schema::hasColumn('posts', $column)) {
                Schema::table('posts', fn (Blueprint $t) => $t->dropColumn($column));
            }
        }
    }
};
