<?php

use Forumwright\Content\RichText;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Posts and replies move from text with **bold** and line breaks to the editor's rich text (cleaned HTML).
 * Each body is converted once: what it showed before, it shows after. Already-converted bodies are left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['posts', 'replies'] as $table) {
            DB::table($table)->where('body', '!=', '')->orderBy('id')->chunkById(500, function ($rows) use ($table): void {
                foreach ($rows as $row) {
                    if (preg_match('~^<(p|h[1-6]|ul|ol|blockquote|pre)[\s>]~i', (string) $row->body)) {
                        continue;
                    }
                    $html = Str::markdown((string) $row->body, ['html_input' => 'escape', 'allow_unsafe_links' => false, 'renderer' => ['soft_break' => "<br>\n"]]);
                    DB::table($table)->where('id', $row->id)->update(['body' => RichText::clean($html)]);
                }
            });
        }
    }

    public function down(): void
    {
        // Rich text stays rich text: the editor can't write the old format.
    }
};
