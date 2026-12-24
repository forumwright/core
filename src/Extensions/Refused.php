<?php

namespace Forumwright\Extensions;

use RuntimeException;

/** The change can't be made, for a reason that is about the extension and not about this server. */
final class Refused extends RuntimeException
{
    public function __construct(string $message, public readonly string $detail = '')
    {
        parent::__construct($message);
    }
}
