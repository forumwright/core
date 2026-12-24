<?php

namespace Forumwright\Database\Factories;

use Forumwright\Access\AccessResolver;
use Forumwright\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    protected $model = User::class;

    protected static ?string $password = null;

    public function definition(): array
    {
        $name = fake()->name();

        return [
            'handle' => substr(strtolower(preg_replace('/[^a-z0-9]+/i', '_', fake()->unique()->userName()) ?? 'member'), 0, 22).'_'.Str::lower(Str::random(4)),
            'display_name' => $name,
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'trust_level' => 1,
            'password' => static::$password ??= 'password',
            'remember_token' => Str::random(10),
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn () => ['email_verified_at' => null]);
    }

    /** Give a core role by key (owner, admin, moderator) after creating. */
    public function withRole(string $key): static
    {
        return $this->afterCreating(function (User $user) use ($key) {
            $roleId = DB::table('roles')->where('key', $key)->value('id');
            DB::table('role_user')->insert(['role_id' => $roleId, 'user_id' => $user->id, 'created_at' => now()]);
            app(AccessResolver::class)->flush();
        });
    }

    public function admin(): static
    {
        return $this->withRole('admin');
    }

    public function owner(): static
    {
        return $this->withRole('owner');
    }

    public function trust(int $level): static
    {
        return $this->state(fn () => ['trust_level' => $level]);
    }
}
