<?php

namespace Forumwright\Forum;

use Forumwright\Models\Post;

/** A discussion's tags were changed. For whoever keeps a copy of them (search). */
final readonly class Refiled
{
    public function __construct(public Post $post) {}
}
