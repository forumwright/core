<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The pictures there are stay as they are: only new uploads get a second, smaller kind of file. */
    public function up(): void
    {
        if (! Schema::hasColumn('page_pictures', 'avif')) {
            Schema::table('page_pictures', fn (Blueprint $t) => $t->boolean('avif')->default(false));
        }
    }

    public function down(): void
    {
        Schema::table('page_pictures', fn (Blueprint $t) => $t->dropColumn('avif'));
    }
};
