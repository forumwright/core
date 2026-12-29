<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A member's passkeys. Nothing in here is secret: the private half never leaves their device. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('passkeys') && ! $this->ours()) {
            throw new RuntimeException('This database already has a table called "'.Schema::getConnection()->getTablePrefix().'passkeys" that belongs to another program. Nothing was changed. Give Forumwright a database of its own, or rename that table.');
        }
        // MySQL and MariaDB keep what an interrupted update already did: the table first, then each index by itself.
        if (! Schema::hasTable('passkeys')) {
            Schema::create('passkeys', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id');
                $table->string('name', 60);
                $table->string('device', 10)->default('computer'); // phone | tablet | computer | key
                $table->char('credential_hash', 64); // SHA-256 of its id: ids can be longer than an index allows, and case matters
                $table->text('record'); // the public key, the counter and what the device said about it (webauthn-lib's CredentialRecord)
                $table->string('site', 255); // the address it was made for, and the only one it works on
                $table->timestamp('last_used_at')->nullable();
                $table->timestamps();
            });
        }
        if (! Schema::hasIndex('passkeys', ['credential_hash'], 'unique')) {
            Schema::table('passkeys', fn (Blueprint $table) => $table->unique('credential_hash'));
        }
        // PostgreSQL makes no index for a foreign key by itself, and a member's page looks them up by it.
        if (! Schema::hasIndex('passkeys', ['user_id'])) {
            Schema::table('passkeys', fn (Blueprint $table) => $table->index('user_id'));
        }
        if (Schema::getForeignKeys('passkeys') === []) {
            Schema::table('passkeys', fn (Blueprint $table) => $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete());
        }
    }

    public function down(): void
    {
        if ($this->ours()) {
            Schema::drop('passkeys');
        }
    }

    /** Other programs in the same database may have passkeys too. */
    private function ours(): bool
    {
        return Schema::hasTable('passkeys') && Schema::hasColumns('passkeys', ['user_id', 'device', 'credential_hash', 'record', 'site', 'last_used_at']);
    }
};
