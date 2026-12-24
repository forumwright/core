<?php

namespace Forumwright\Helper;

use Forumwright\Models\Post;
use Forumwright\Models\Reply;

/** A new post or reply people can see now: just written, or let out by a moderator. Fired once, after it is saved. */
final readonly class Announced
{
    public function __construct(public Post|Reply $subject) {}
}
