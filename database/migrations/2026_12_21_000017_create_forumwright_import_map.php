<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What an import already brought over (source, kind, old id → new id): a re-run skips it, so imports resume and catch up. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_map', function (Blueprint $t) {
            $t->id();
            $t->string('source', 20);
            $t->string('kind', 20);
            $t->unsignedBigInteger('source_id');
            $t->unsignedBigInteger('target_id');
            $t->unique(['source', 'kind', 'source_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_map');
    }
};
