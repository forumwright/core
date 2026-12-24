<?php

namespace Forumwright\Access;

use Closure;
use Forumwright\Models\User;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie as SetCookie;

/**
 * How often one account's password can be guessed, whatever address the guesses come from. A stranger mustn't be able to lock
 * the owner out that way, so a browser that signed in to the account before has a count of its own.
 */
final class PasswordGuesses
{
    public const COOKIE = 'forumwright_known';

    public const TRIES = 20;

    private const WINDOW = 900;

    public const DAYS = 180;

    private const ACCOUNTS = 5; // that one browser is remembered for

    public function __construct(private readonly RateLimiter $limiter, private readonly Request $request) {}

    /**
     * Before a password is even looked at. Counted first, so that a hundred tries at the same moment aren't all let through.
     *
     * @param  string  $field  "email" or "handle"
     * @return array{Closure(): void, int} what takes the try back when it wasn't a wrong password, and the seconds to wait (0: go on)
     */
    public function take(string $field, string $value): array
    {
        $user = User::query()->where($field, $value)->first();
        // As the account has it: a database may take "Ánna" for "anna", which must not be a second count. The count is for each
        // name and not each account, so nobody learns which email belongs to which handle, or whether there is an account.
        $key = 'password-guesses:'.hash('sha256', $field.'|'.self::name($user === null ? $value : (string) $user->getAttribute($field)).'|'.($user !== null && $this->knows($user) ? 'known' : ''));
        if ($this->limiter->hit($key, self::WINDOW) > self::TRIES) {
            return [fn () => null, max(1, $this->limiter->availableIn($key))];
        }

        return [function () use ($key): void {
            $this->limiter->decrement($key, self::WINDOW);
        }, 0];
    }

    /** The one form of a name that is counted. */
    public static function name(string $value): string
    {
        return Str::lower(ltrim(trim(\Normalizer::normalize($value) ?: $value), '@'));
    }

    /** What someone who has to wait is told. The same with and without an account. */
    public static function wait(int $seconds): string
    {
        return trans_choice('forumwright::auth.guesses', $minutes = (int) ceil($seconds / 60), ['minutes' => $minutes]);
    }

    /** Whether this browser signed in to this account before, with the password it has now. */
    public function knows(User $user): bool
    {
        foreach ($this->remembered() as [$id, $proof]) {
            if ($id === $user->id && hash_equals(self::proof($user), $proof)) {
                return true;
            }
        }

        return false;
    }

    /** This browser signed in to the account, or set its password from the email. */
    public function remember(User $user): SetCookie
    {
        $others = array_values(array_filter($this->remembered(), fn (array $a) => $a[0] !== $user->id));
        $list = array_slice([[$user->id, self::proof($user)], ...$others], 0, self::ACCOUNTS);

        return Cookie::make(self::COOKIE, (string) json_encode($list), self::DAYS * 1440, null, null, $this->request->isSecure() ?: null, true, false, 'lax');
    }

    /** @return list<array{int, string}> */
    private function remembered(): array
    {
        $out = [];
        $cookie = $this->request->cookie(self::COOKIE);
        foreach (is_string($cookie) ? (array) json_decode($cookie, true) : [] as $a) {
            if (is_array($a) && is_int($a[0] ?? null) && is_string($a[1] ?? null)) {
                $out[] = [$a[0], $a[1]];
            }
        }

        return $out;
    }

    /** Made from the password's hash with the site's key: worthless once the password changes, and it tells nothing about it. */
    private static function proof(User $user): string
    {
        return hash_hmac('sha256', 'forumwright-known|'.$user->id.'|'.$user->getAuthPassword(), (string) config('app.key'));
    }
}
