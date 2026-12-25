<?php

namespace Forumwright\Support;

/**
 * What somebody writes stays in their browser until the server has it: the box sends a ticket along (editor.js), and once the text is
 * saved, the pages after that carry the ticket (data-fw-arrived). Only then the browser forgets the draft (app.js). In the session, and
 * not just for the next page: another tab may be quicker, or the answer to the post may never arrive.
 */
final class Drafts
{
    private const KEY = 'fw_arrived';

    /** The text sent with this ticket is saved. */
    public static function arrived(mixed $ticket): void
    {
        if (is_string($ticket) && preg_match('/^[a-z0-9]{8,40}$/D', $ticket) === 1 && ! self::has($ticket)) {
            session()->put(self::KEY, array_slice([...self::all(), $ticket], -6));
        }
    }

    /** The same post again: a page sent twice because its answer got lost. */
    public static function has(mixed $ticket): bool
    {
        return is_string($ticket) && in_array($ticket, self::all(), true);
    }

    /** @return list<string> */
    public static function all(): array
    {
        $kept = session(self::KEY);

        return is_array($kept) ? array_values(array_filter($kept, 'is_string')) : [];
    }
}
