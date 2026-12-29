<?php

namespace Forumwright\Support;

use Illuminate\Support\Facades\DB;

/**
 * Whoever writes under the same thing goes one after the other: replies in a discussion, votes in a poll. Without it each new
 * row holds its parent a little, each then wants to raise the parent's number, and MySQL and MariaDB turn all but one away
 * with an error. Call it first in the transaction: what's read before the wait would be out of date.
 */
final class InTurn
{
    /** For the rare two that still wait for each other: the database undoes one, and that one tries again. */
    public const TRIES = 3;

    /** Several at once always in the same order, so two never wait for each other. */
    public static function hold(string $table, ?int ...$ids): void
    {
        $ids = array_unique(array_filter($ids));
        sort($ids);
        foreach ($ids as $id) {
            DB::table($table)->where('id', $id)->lockForUpdate()->value('id');
        }
    }

    /** Holds it only as a new row under it does, for whoever holds something else next. The order: a discussion, a reply, a member. */
    public static function under(string $table, ?int $id): void
    {
        $id === null ?: DB::table($table)->where('id', $id)->sharedLock()->value('id');
    }
}
