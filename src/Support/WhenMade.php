<?php

namespace Forumwright\Support;

use Closure;
use Illuminate\Contracts\Container\Container;

/**
 * Adding to something others share: the admin's pages, blocks, the schedule. afterResolving() alone only hears about what is made
 * from now on, so whoever came after the first one to ask added to nothing: with an extension that had an admin page, Pro's were gone.
 */
final class WhenMade
{
    /** Exactly once for each one that is made, also when it's there already. */
    public static function tell(Container $app, string $what, Closure $add): void
    {
        $there = $app->resolved($what) ? $app->make($what) : null; // before listening: one that has to be made anew for this isn't told twice
        $app->afterResolving($what, $add);
        if ($there !== null) {
            $add($there, $app);
        }
    }
}
