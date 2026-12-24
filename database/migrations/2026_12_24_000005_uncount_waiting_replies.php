<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Replies that wait for a moderator (or were turned down) used to count in their thread and move it up. */
return new class extends Migration
{
    public function up(): void
    {
        $waiting = fn () => DB::table('replies')->whereNotNull('held_at');
        foreach ($waiting()->distinct()->pluck('post_id') as $id) {
            $seen = DB::table('replies')->where('post_id', $id)->whereNull('held_at');
            DB::table('posts')->where('id', $id)->update([
                'replies_count' => (clone $seen)->count(),
                'last_reply_at' => (clone $seen)->max('created_at') ?? DB::table('posts')->where('id', $id)->value('created_at'),
            ]);
        }
        foreach ($waiting()->whereNotNull('parent_id')->distinct()->pluck('parent_id') as $id) {
            DB::table('replies')->where('id', $id)->update(['children_count' => DB::table('replies')->where('parent_id', $id)->whereNull('held_at')->count()]);
        }
    }

    public function down(): void {}
};
