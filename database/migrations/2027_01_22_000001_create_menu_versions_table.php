<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What the menu builder works with: the one draft, and the last menus that were live. Pages never read it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('menu_versions'); // half made by an update that was cut off; nothing writes here before the update is through
        Schema::create('menu_versions', function (Blueprint $t) {
            $t->id();
            $t->boolean('draft')->nullable()->unique(); // yes for the one draft, null for the others: so there's never a second one
            $t->json('menus');
            $t->unsignedInteger('turn')->default(0);
            $t->foreignId('by_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('live_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_versions');
    }
};
