<?php

namespace Forumwright\Import;

use Forumwright\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** The members an import brought in who still need an invite: new accounts here, never signed in, not yet emailed. */
final class ImportInvites
{
    /** @return Builder<User> */
    public static function waiting(string $source): Builder
    {
        return User::query()->active()
            ->whereIn('id', DB::table('import_map')->select('target_id')->where('source', $source)->where('kind', 'user'))
            ->whereNull('last_seen_at')
            ->where('email', 'not like', 'imported-%@invalid.example')
            ->whereNotIn('id', DB::table('import_invites')->select('user_id'));
    }
}
