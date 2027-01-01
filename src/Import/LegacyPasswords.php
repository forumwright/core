<?php

namespace Forumwright\Import;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Old forums' password hashes, so imported members keep their password: phpBB's phpass ($H$, $P$), XenForo 1's
 * salted SHA, Discourse's PBKDF2. Checked once, at the first sign-in, then the password is stored as bcrypt and the
 * old hash is dropped. (bcrypt hashes from Flarum, newer phpBB and XenForo 2 need none of this.)
 */
final class LegacyPasswords
{
    /** Before the normal sign-in check: a correct old password becomes the member's bcrypt password. */
    public static function upgrade(string $field, string $value, string $password): void
    {
        $row = DB::table('users')->where($field, $value)->whereNotNull('legacy_password')->first(['id', 'legacy_password']);
        if ($row === null) {
            return;
        }
        $legacy = json_decode((string) $row->legacy_password, true);
        if (is_array($legacy) && self::check($password, $legacy)) {
            DB::table('users')->where('id', $row->id)->update(['password' => Hash::make($password), 'legacy_password' => null]);
        }
    }

    /** How much work an old hash may ask for at a sign-in. One that asks for more wasn't written by the old forum: it's a wrong password. */
    private const PHPASS_ROUNDS = 24; // 2^24; phpBB writes 2^11 to 2^13

    private const PBKDF2_ROUNDS = 5_000_000; // Discourse writes 64,000 to 600,000

    /** @param array<string, mixed> $legacy */
    public static function check(string $password, array $legacy): bool
    {
        $hash = (string) ($legacy['hash'] ?? '');
        $rounds = (int) ($legacy['iterations'] ?? 64000);

        return match ($legacy['algo'] ?? '') {
            'phpass' => hash_equals($hash, self::phpass($password, $hash)),
            'pbkdf2_sha256' => $rounds >= 1 && $rounds <= self::PBKDF2_ROUNDS && $hash !== '' && strlen($hash) <= 128
                && hash_equals(strtolower($hash), hash_pbkdf2('sha256', $password, (string) ($legacy['salt'] ?? ''), $rounds, strlen($hash))),
            'xf_core' => hash_equals($hash, hash($f = ($legacy['func'] ?? 'sha256') === 'sha1' ? 'sha1' : 'sha256', hash($f, $password).(string) ($legacy['salt'] ?? ''))),
            default => false,
        };
    }

    /**
     * Store a member's old hash, and a random bcrypt password until they first sign in.
     *
     * @param  array<string, mixed>  $legacy
     * @return array{password: string, legacy_password: string|false}
     */
    public static function columns(array $legacy): array
    {
        return ['password' => self::nobodys(), 'legacy_password' => json_encode($legacy)];
    }

    /**
     * The hash of a password nobody knows, for members who can't sign in with one yet. Made once in a run and the same for all of
     * them: a real one takes a quarter of a second, which is hours for a big community.
     */
    public static function nobodys(): string
    {
        static $hash = null;

        return $hash ??= Hash::make(bin2hex(random_bytes(32)));
    }

    /** The portable phpass hash ($H$ / $P$) of a password, with the settings of an existing hash. */
    public static function phpass(string $password, string $setting): string
    {
        $itoa = './0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';
        if (! in_array(substr($setting, 0, 3), ['$H$', '$P$'], true) || strlen($setting) < 12) {
            return '*';
        }
        $log = strpos($itoa, $setting[3]);
        if ($log === false || $log > self::PHPASS_ROUNDS) {
            return '*';
        }
        $count = 1 << $log;
        $salt = substr($setting, 4, 8);
        $hash = md5($salt.$password, true);
        do {
            $hash = md5($hash.$password, true);
        } while (--$count);

        $out = substr($setting, 0, 12);
        $i = 0;
        $len = 16;
        do {
            $v = ord($hash[$i++]);
            $out .= $itoa[$v & 0x3F];
            if ($i < $len) {
                $v |= ord($hash[$i]) << 8;
            }
            $out .= $itoa[($v >> 6) & 0x3F];
            if ($i++ >= $len) {
                break;
            }
            if ($i < $len) {
                $v |= ord($hash[$i]) << 16;
            }
            $out .= $itoa[($v >> 12) & 0x3F];
            if ($i++ >= $len) {
                break;
            }
            $out .= $itoa[($v >> 18) & 0x3F];
        } while ($i < $len);

        return $out;
    }
}
