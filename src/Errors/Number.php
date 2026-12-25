<?php

namespace Forumwright\Errors;

use Throwable;
use WeakMap;

/** A short number for one error: the page shows it, and the log has it beside the reason. */
final class Number
{
    /** @var WeakMap<Throwable, string>|null */
    private static ?WeakMap $given = null;

    public static function of(Throwable $e): string
    {
        while ($e->getPrevious() !== null) { // Laravel wraps it between the log and the page
            $e = $e->getPrevious();
        }
        self::$given ??= new WeakMap;
        if (! isset(self::$given[$e])) {
            $letters = '23456789ABCDEFGHJKMNPQRSTVWXYZ'; // none that look like another
            $number = '';
            for ($i = 0; $i < 8; $i++) {
                $number .= ($i === 4 ? '-' : '').$letters[random_int(0, strlen($letters) - 1)];
            }
            self::$given[$e] = $number;
        }

        return self::$given[$e];
    }
}
