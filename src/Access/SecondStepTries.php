<?php

namespace Forumwright\Access;

use Forumwright\Mail\Owed;
use Forumwright\Models\User;
use Illuminate\Cache\RateLimiter;

/**
 * Wrong codes at the second step, counted for a day, whichever page asked. After the first five the member hears that
 * somebody has their password; after twenty the second step waits until the next day. A new password begins anew, and so
 * does getting in. A browser that signed in to the account before isn't made to wait: nobody locks the member out this way.
 */
final class SecondStepTries
{
    public const TELL_AFTER = 5;

    public const A_DAY = 20;

    private const DAY = 86400;

    public function __construct(private readonly RateLimiter $limiter, private readonly PasswordGuesses $guesses, private readonly Owed $owed) {}

    /** Whether the second step has to wait: what to say, or null. */
    public function waits(User $user): ?string
    {
        return ! $this->guesses->knows($user) && $this->limiter->tooManyAttempts(self::key($user), self::A_DAY) ? __('forumwright::auth.code_tomorrow') : null;
    }

    public function wrong(User $user): void
    {
        if ($this->limiter->hit(self::key($user), self::DAY) === self::TELL_AFTER) {
            $this->owed->send($user, Owed::WRONG_CODES);
        }
    }

    public function clear(User $user): void
    {
        $this->limiter->clear(self::key($user));
    }

    private static function key(User $user): string
    {
        return 'login-code-day:'.$user->id;
    }
}
