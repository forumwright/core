<?php

namespace Forumwright\Embeds;

use Forumwright\Models\User;

/**
 * A kind of place on this site whose links open up in a post: a discussion, a group, a course. It's asked anew each time a page
 * is shown, for the very person who's reading, and nothing of it is kept.
 *
 * For extensions too, through Extend\Embed. This stays as it is within a major version.
 */
interface Place
{
    /**
     * Which of these an address leads to, or null when it's something else. Only looks at the words, asks nothing.
     *
     * @param  string  $path  without the site and without a slash in front: "d/12-a-title"
     * @param  string  $part  what stands behind the #, or ''
     */
    public function key(string $path, string $part): ?string;

    /**
     * Those of them this reader may open, each with the view that draws it. Leave out the others without a word: their links
     * stay plain links. However many are asked for, it takes the same few queries.
     *
     * @param  non-empty-list<string>  $keys
     * @return array<int|string, array{0: string, 1: array<string, mixed>}> key => the view and what it needs; it also gets $url and $small. PHP turns a key like "12" into a number, that's fine
     */
    public function open(array $keys, ?User $reader): array;
}
