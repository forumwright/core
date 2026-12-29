<?php

namespace Forumwright\Menu;

use RuntimeException;

/** Somebody else changed the draft since this one was read. Nothing was overwritten. */
final class DraftMoved extends RuntimeException
{
    public function __construct(public readonly int $turn, public readonly ?string $by)
    {
        parent::__construct('The menu\'s draft was changed by somebody else.');
    }
}
