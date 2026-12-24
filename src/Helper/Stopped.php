<?php

namespace Forumwright\Helper;

use RuntimeException;

/** No call was made, because a limit doesn't allow it: month, hour or minute. */
final class Stopped extends RuntimeException
{
    public function __construct(public readonly string $limit)
    {
        parent::__construct('Not sent: the '.$limit.'’s limit.');
    }
}
