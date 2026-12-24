<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Email that arrives: which members' addresses stopped working (kept on the member, so showing it costs no query),
 * a new address waiting to be confirmed, and how much was sent each day.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('pending_email')->nullable();
            $t->string('email_problem', 8)->nullable(); // gone: the mailbox doesn't exist; spam: they marked one as spam
            $t->string('email_problem_kind', 12)->nullable(); // which email they marked
            $t->string('email_problem_said', 500)->nullable(); // what their mail server answered
            $t->timestamp('email_problem_at')->nullable();
            $t->index(['email_problem', 'email_problem_at']);
        });
        Schema::create('mail_days', function (Blueprint $t) {
            $t->id();
            $t->date('day');
            $t->string('kind', 12); // digest, replies, messages, account, other; bounced and spam count reports
            $t->unsignedInteger('n')->default(0);
            $t->unique(['day', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_days');
        Schema::table('users', function (Blueprint $t) {
            $t->dropIndex(['email_problem', 'email_problem_at']);
            $t->dropColumn(['pending_email', 'email_problem', 'email_problem_kind', 'email_problem_said', 'email_problem_at']);
        });
    }
};
