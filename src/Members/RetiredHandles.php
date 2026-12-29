<?php

namespace Forumwright\Members;

use Forumwright\Access\AuditLog;
use Forumwright\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The @handles of erased accounts aren't given to someone else, so an old mention or link never points at a stranger.
 * Only a fingerprint made with the site's own key is kept: enough to say no to the same handle, not to read it back.
 */
final class RetiredHandles
{
    public static function has(string $handle): bool
    {
        return DB::table('retired_handles')->whereIn('hash', self::fingerprints($handle))->exists();
    }

    public static function retire(User $user): void
    {
        // Someone who never confirmed their email and never wrote anything: nothing points at them.
        $known = $user->email_verified_at !== null || DB::table('posts')->where('user_id', $user->id)->exists() || DB::table('replies')->where('user_id', $user->id)->exists();
        if ($known && ! Handle::isReserved((string) $user->handle)) {
            DB::table('retired_handles')->insertOrIgnore(['hash' => self::fingerprints((string) $user->handle)[0], 'created_at' => now()]);
        }
    }

    /** The name in the address of a group that was deleted. */
    public static function keep(string $name): void
    {
        DB::table('retired_handles')->insertOrIgnore(['hash' => self::fingerprints($name)[0], 'created_at' => now()]);
    }

    /** The owner lets a handle be used again. The log says that it happened, not which: the handle may be someone's name. */
    public static function release(User $by, string $handle): bool
    {
        $gone = DB::table('retired_handles')->whereIn('hash', self::fingerprints($handle))->delete() > 0;
        if ($gone) {
            app(AuditLog::class)->record($by, 'member.handle_release');
        }

        return $gone;
    }

    /** @return non-empty-list<string> with the site's key first, then the ones it had before (APP_PREVIOUS_KEYS) */
    public static function fingerprints(string $handle): array
    {
        return array_map(fn (string $key) => hash_hmac('sha256', 'handle|'.Handle::normalize($handle), $key), [(string) config('app.key'), ...array_values((array) config('app.previous_keys'))]);
    }
}
