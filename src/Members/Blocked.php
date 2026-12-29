<?php

namespace Forumwright\Members;

/** One member blocked another: whatever the two have going on ends (Pro: a call). */
final class Blocked
{
    public function __construct(public readonly int $blockerId, public readonly int $blockedId) {}
}
