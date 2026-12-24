<?php

namespace Forumwright\Helper;

use Forumwright\Members\Handle;
use Forumwright\Models\User;
use Illuminate\Support\Str;

/** The helper's own account. Nobody can sign in to it: its password is random and its address can't receive mail. */
final class Account
{
    public function __construct(private readonly Setup $setup) {}

    public function get(): ?User
    {
        return ($id = $this->setup->userId()) === null ? null : User::query()->find($id);
    }

    /** Why it can't post, whatever the switch says: gone (deleted or erased) or suspended. Null: it can. */
    public function trouble(): ?string
    {
        $user = $this->get();

        return match (true) {
            $user === null, $user->anonymized_at !== null => 'gone',
            $user->isSuspended() => 'suspended',
            default => null,
        };
    }

    /** Makes it the first time; later only its name changes, so old links keep working. */
    public function named(string $name): User
    {
        $name = mb_substr(trim($name), 0, 40) ?: 'Helper';
        $user = $this->get();
        if ($user === null || $user->anonymized_at !== null) {
            $user = new User(['handle' => $this->freeHandle($name), 'display_name' => $name, 'email' => 'helper-'.Str::lower(Str::random(16)).'@invalid.invalid', 'password' => Str::random(64)]);
            $user->forceFill(['email_verified_at' => now(), 'trust_locked' => true, 'messages_from' => 'nobody', 'show_online' => false, 'online_to' => 'nobody',
                'notify_digest' => 'off', 'notify_message_email' => false, 'fed_share' => false])->save();
        } elseif ($user->display_name !== $name) {
            $user->forceFill(['display_name' => $name])->save();
        }
        $this->setup->save(['user' => $user->id, 'name' => $name]);

        return $user;
    }

    private function freeHandle(string $name): string
    {
        $base = mb_substr(Handle::normalize((string) preg_replace('/[^A-Za-z0-9_]+/', '', Str::ascii($name))), 0, 24);
        $base = mb_strlen($base) < 3 ? 'helper' : $base;
        for ($n = 1; ; $n++) {
            $handle = $n === 1 ? $base : $base.$n;
            if (validator(['handle' => $handle], ['handle' => Handle::rules()])->passes()) {
                return $handle;
            }
        }
    }
}
