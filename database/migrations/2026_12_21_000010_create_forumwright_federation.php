<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Federation (ActivityPub): keys for our actors (members, groups, the site), the people on other servers we've
 * met, who follows whom from elsewhere, and markers for members mirrored from elsewhere and posts that came in.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fed_keys', function (Blueprint $table) {
            $table->id();
            $table->string('owner_type', 10); // user, group, site
            $table->unsignedBigInteger('owner_id');
            $table->text('public_key');
            $table->text('private_key'); // encrypted with the app key
            $table->timestamp('created_at')->nullable();
            $table->unique(['owner_type', 'owner_id']);
        });
        Schema::create('fed_remote_actors', function (Blueprint $table) {
            $table->id();
            $table->char('uri_hash', 64)->unique();
            $table->string('uri', 500);
            $table->string('inbox', 500);
            $table->string('shared_inbox', 500)->nullable();
            $table->string('handle', 200)->nullable(); // name@domain
            $table->string('name', 200)->nullable();
            $table->string('icon_url', 500)->nullable();
            $table->string('profile_url', 500)->nullable();
            $table->string('domain', 191);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete(); // their mirrored member here
            $table->timestamp('fetched_at')->nullable();
            $table->timestamps();
            $table->index('domain');
        });
        Schema::create('fed_followers', function (Blueprint $table) {
            $table->id();
            $table->string('owner_type', 10); // user, group
            $table->unsignedBigInteger('owner_id');
            $table->foreignId('remote_actor_id')->constrained('fed_remote_actors')->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->unique(['owner_type', 'owner_id', 'remote_actor_id']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('fed_share')->default(true); // their public posts go to the fediverse
            $table->unsignedBigInteger('fed_remote_actor_id')->nullable()->index(); // set: a member mirrored from elsewhere
        });
        foreach (['posts', 'replies'] as $t) {
            Schema::table($t, function (Blueprint $table) {
                $table->string('fed_object', 500)->nullable(); // where it came from, for posts that arrived from elsewhere
                $table->char('fed_object_hash', 64)->nullable()->unique();
            });
        }
    }

    public function down(): void
    {
        foreach (['posts', 'replies'] as $t) {
            Schema::table($t, fn (Blueprint $table) => $table->dropColumn(['fed_object', 'fed_object_hash']));
        }
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['fed_share', 'fed_remote_actor_id']));
        Schema::dropIfExists('fed_followers');
        Schema::dropIfExists('fed_remote_actors');
        Schema::dropIfExists('fed_keys');
    }
};
