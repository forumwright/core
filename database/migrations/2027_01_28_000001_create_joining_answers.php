<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What members answered to the owner's own questions when they joined (Joining\Answers). The questions are in the settings. */
return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        // Made again from the start: a run that was cut off may have left it without its key, and nothing writes to it before this is through.
        Schema::dropIfExists('joining_answers');
        Schema::create('joining_answers', function (Blueprint $t) {
            $t->foreignId('user_id')->primary()->constrained('users')->cascadeOnDelete();
            $t->text('answers');
            $t->string('spared', 20)->nullable(); // why nobody asked them: Joining\Questions::BUYS or INVITED
            $t->timestamp('created_at')->nullable();
            $t->timestamp('delete_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('joining_answers');
    }
};
