<?php

namespace Forumwright\Search;

/**
 * What readers get of these articles is different now: published, edited, moved, taken back or deleted. Fire it after
 * saving. Nobody listens on a site without a search engine.
 */
final readonly class ArticlesChanged
{
    /** @param list<int> $ids */
    public function __construct(public array $ids) {}
}
