<?php

namespace Forumwright\Mail;

use DateTimeInterface;

/**
 * For whatever sends an email from the queue, a job or a mailable: `use WaitsForHost;`. A mail host over its limit costs it no tries:
 * it waits, for a day at most. Three real errors are enough to give up. A job that does more than send the email calls
 * HostTakesMail::through() around the sending itself, and leaves middleware() empty.
 */
trait WaitsForHost
{
    public int $maxExceptions = 3;

    public int $backoff = 120;

    public function retryUntil(): DateTimeInterface
    {
        return now()->addDay();
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [new HostTakesMail];
    }
}
