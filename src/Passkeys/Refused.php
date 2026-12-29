<?php

namespace Forumwright\Passkeys;

use RuntimeException;

/** A passkey's answer we don't accept. The message is for the person; why exactly is for the log. */
final class Refused extends RuntimeException
{
    public static function because(string $why, string $key = 'wrong'): self
    {
        return new self(__('forumwright::passkeys.'.$key), 0, new RuntimeException($why));
    }
}
