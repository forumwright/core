<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Emails about accounts that the mail server wouldn't take: what to send, to whom and until when (Mail\Owed). Never the email or its link. */
return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        if (! Schema::hasTable('mail_owed')) {
            Schema::create('mail_owed', function (Blueprint $t): void {
                $t->id();
                $t->unsignedBigInteger('user_id');
                $t->string('kind', 20);
                $t->string('address')->default(''); // only where it goes somewhere else than to their address now
                $t->dateTime('until')->useCurrent();
                $t->timestamps();
            });
        }
        if (! Schema::hasIndex('mail_owed', ['user_id', 'kind', 'address'], 'unique')) {
            Schema::table('mail_owed', fn (Blueprint $t) => $t->unique(['user_id', 'kind', 'address']));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_owed');
    }
};
