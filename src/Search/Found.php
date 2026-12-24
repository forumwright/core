<?php

namespace Forumwright\Search;

/** What an engine found: "p12" is a post, "r34" a reply, "a56" an article. */
final readonly class Found
{
    /** @param list<string> $ids */
    public function __construct(public array $ids, public bool $more = false) {}
}
