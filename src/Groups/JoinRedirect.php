<?php

namespace Forumwright\Groups;

use RuntimeException;

/** Joining this group happens elsewhere first (a checkout): the Join button sends the member there. */
final class JoinRedirect extends RuntimeException
{
    public function __construct(public readonly string $url)
    {
        parent::__construct('Join elsewhere first: '.$url);
    }
}
