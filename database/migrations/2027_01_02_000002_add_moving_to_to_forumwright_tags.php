<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A tag being deleted while it's in use: where its discussions are going. */
return new class extends Migration
{
    public function up(): void
    {
        // Two steps on MySQL and MariaDB: an update stopped between them is finished by running it again.
        if (! Schema::hasColumn('tags', 'moving_to')) {
            Schema::table('tags', fn (Blueprint $t) => $t->unsignedBigInteger('moving_to')->nullable());
        }
        if (! in_array(['moving_to'], array_column(Schema::getForeignKeys('tags'), 'columns'), true)) {
            Schema::table('tags', fn (Blueprint $t) => $t->foreign('moving_to')->references('id')->on('tags')->nullOnDelete());
        }
    }

    public function down(): void
    {
        Schema::table('tags', fn (Blueprint $t) => $t->dropConstrainedForeignId('moving_to'));
    }
};
