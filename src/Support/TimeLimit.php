<?php

namespace Forumwright\Support;

/**
 * More time for long work, where the host allows it. Some hosts switch set_time_limit() off, and calling a function
 * that is switched off is an error no @ can hide, so it is always asked for through here.
 */
final class TimeLimit
{
    /** @param int $seconds 0 for no limit */
    public static function raise(int $seconds): void
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit($seconds);
        }
    }
}
