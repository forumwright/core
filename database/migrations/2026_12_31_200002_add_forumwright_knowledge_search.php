<?php

use Forumwright\Models\KbArticle;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The words of an article, without its HTML, and the index search uses. Each step looks whether it's done, so a run that
 * was cut off is finished by running it again.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        if (! Schema::hasColumn('kb_articles', 'words')) {
            Schema::table('kb_articles', fn (Blueprint $t) => $t->longText('words')->nullable());
        }
        DB::table('kb_articles')->whereNotNull('body')->whereNull('words')->select(['id', 'body', 'summary'])->chunkById(100, function ($rows) {
            foreach ($rows as $row) {
                DB::table('kb_articles')->where('id', $row->id)->update(['words' => KbArticle::words((string) $row->body, $row->summary)]);
            }
        });
        if (DB::getDriverName() === 'pgsql') {
            // The same expression as Search::fullText() asks for. Its name starts with the connection's prefix: index
            // names are shared by everything in a schema.
            $p = DB::getTablePrefix();
            DB::statement("create index if not exists {$p}kb_articles_search_index on {$p}kb_articles using gin (to_tsvector('english', coalesce(title, '') || ' ' || coalesce(words, '')))");
        } elseif (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true) && ! Schema::hasIndex('kb_articles', ['title', 'words'], 'fulltext')) {
            Schema::table('kb_articles', fn (Blueprint $t) => $t->fullText(['title', 'words']));
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('drop index if exists '.DB::getTablePrefix().'kb_articles_search_index');
        }
        Schema::table('kb_articles', function (Blueprint $t) {
            if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
                $t->dropFullText(['title', 'words']);
            }
            $t->dropColumn('words');
        });
    }
};
