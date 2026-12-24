<?php

namespace Forumwright\Members;

use Carbon\CarbonImmutable;
use Forumwright\Import\ForumImporter;
use Forumwright\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Things a member is shown once, the first time they matter to them: how the editor works, for one. What they've closed
 * stays closed, on every device. One such thing per visit: whoever closed one just now gets the next one another time.
 */
final class FirstLooks
{
    public const EDITOR = 'editor';

    /** Whoever wrote this many posts and replies here knows the editor. */
    private const KNOWS = 3;

    /** Cheap enough for any page: it only reads the member, who is there already. */
    public function open(?User $user, string $what): bool
    {
        return $user !== null && ! in_array($what, $this->seen($user), true) && session('first_look', $what) === $what;
    }

    /** Asked once they start writing. Whoever knows the editor already is never asked about again. */
    public function shows(User $user, string $what): bool
    {
        if (! $this->open($user, $what)) {
            return false;
        }
        if ($what === self::EDITOR && $this->hasWritten($user)) {
            $this->done($user, $what, shown: false);

            return false;
        }

        return true;
    }

    public function done(User $user, string $what, bool $shown = true): void
    {
        if ($shown) {
            session(['first_look' => $what]);
        }
        DB::transaction(function () use ($user, $what): void {
            $now = User::query()->whereKey($user->id)->lockForUpdate()->first(['id', 'first_looks']);
            if ($now !== null && ! in_array($what, $this->seen($now), true)) {
                User::query()->whereKey($user->id)->toBase()->update(['first_looks' => implode(',', [...$this->seen($now), $what])]);
            }
        });
    }

    /** @return list<string> */
    public function seen(User $user): array
    {
        return array_values(array_filter(explode(',', (string) $user->first_looks)));
    }

    /** What came over from an old forum was written in the old forum's editor, so it doesn't count. */
    private function hasWritten(User $user): bool
    {
        $since = ForumImporter::lastStarted();
        $count = 0;
        foreach (['posts', 'replies'] as $table) {
            $count += DB::table($table)->where('user_id', $user->id)->orderByDesc('id')->limit(self::KNOWS)->pluck('created_at')
                ->filter(fn ($at) => $since === null || CarbonImmutable::parse((string) $at)->greaterThan($since))->count();
        }

        return $count >= self::KNOWS;
    }
}
