<?php

namespace Forumwright\Groups;

use Forumwright\Door\Door;
use Forumwright\Members\RetiredHandles;
use Forumwright\Models\Group;
use Illuminate\Support\Facades\DB;

/**
 * What stays of a deleted group: its number, a fingerprint of its address, and whether visitors could read it. An old
 * link to such a one says that it's gone; any other says no more than a link to nothing.
 */
final class GoneGroups
{
    /** While it still is what it was. */
    public static function note(Group $group): void
    {
        // A public group can be closed to visitors by a rule or by their role. A closed community counts as open here: this is kept, and it may open.
        $read = app(Door::class)->asIfOpen(fn (): bool => app(GroupAccess::class)->canView(null, $group));
        DB::table('gone_groups')->insert(['group_id' => $group->id, 'address' => RetiredHandles::fingerprints($group->slug)[0], 'was_public' => $read, 'created_at' => now()]);
        RetiredHandles::keep($group->slug); // @street was the group on other networks: nobody else gets the name, member or group
    }

    public static function wasPublicAt(string $slug): bool
    {
        return DB::table('gone_groups')->whereIn('address', RetiredHandles::fingerprints($slug))->where('was_public', true)->exists();
    }

    public static function wasPublic(int $id): bool
    {
        return DB::table('gone_groups')->where('group_id', $id)->where('was_public', true)->exists();
    }
}
