<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The opening day (Door\Opening): who has been written to, and links to a first password that hold for two weeks. */
return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        // Made again from the start: a run that was cut off may have left one without its key, and nothing writes to them before this is through.
        Schema::dropIfExists('opening_emails');
        Schema::create('opening_emails', function (Blueprint $t) {
            $t->foreignId('user_id')->primary()->constrained('users')->cascadeOnDelete();
            $t->timestamp('sent_at')->nullable(); // empty: their address was refused
        });
        Schema::dropIfExists('opening_tokens');
        Schema::create('opening_tokens', function (Blueprint $t) {
            $t->string('email')->primary();
            $t->string('token');
            $t->timestamp('created_at')->nullable();
        });
        if (! Schema::hasColumn('import_map', 'made_at')) { // when an account came: whoever was seen before that was seen in the old place
            Schema::table('import_map', fn (Blueprint $t) => $t->timestamp('made_at')->nullable());
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('opening_emails');
        Schema::dropIfExists('opening_tokens');
        if (Schema::hasColumn('import_map', 'made_at')) {
            Schema::table('import_map', fn (Blueprint $t) => $t->dropColumn('made_at'));
        }
    }
};
