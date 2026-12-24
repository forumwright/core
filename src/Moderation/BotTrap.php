<?php

namespace Forumwright\Moderation;

use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * The no-CAPTCHA bot trap on writing forms: a field people never see (bots fill every field) and a signed time the
 * form was shown (a post that never loaded our form, or one from yesterday, is refused). Sign-up has its own copy
 * with a minimum time too.
 */
final class BotTrap
{
    public const MAX_AGE = 86400;

    /** For a plain form: the signed time it was shown. */
    public static function stamp(): string
    {
        return Crypt::encryptString((string) now()->getTimestamp());
    }

    /**
     * Whether a submission looks like a person: the trap field empty, and the form shown by us within a day (at least
     * $minSeconds ago: signed-in forms use 0, since a draft brought back after a reload can rightly go at once).
     */
    public static function passes(?string $honeypot, string|int|null $startedAt, int $minSeconds = 0): bool
    {
        if ($honeypot !== null && $honeypot !== '') {
            return false;
        }
        if (is_string($startedAt)) {
            try {
                $startedAt = (int) Crypt::decryptString($startedAt);
            } catch (Throwable) {
                return false;
            }
        }
        $age = now()->getTimestamp() - (int) $startedAt;

        return $startedAt !== null && $startedAt > 0 && $age >= $minSeconds && $age <= self::MAX_AGE;
    }
}
