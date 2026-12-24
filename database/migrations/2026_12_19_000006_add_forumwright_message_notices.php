<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Email notices for new messages: the member's choice, and which message each participant was last emailed about. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('notify_message_email')->default(true);
        });
        Schema::table('conversation_participants', function (Blueprint $table) {
            $table->unsignedBigInteger('emailed_message_id')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('conversation_participants', function (Blueprint $table) {
            $table->dropColumn('emailed_message_id');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('notify_message_email');
        });
    }
};
