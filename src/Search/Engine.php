<?php

namespace Forumwright\Search;

/**
 * A search engine beside the database (Forumwright Pro has them). It only ever answers with ids: Search checks every one
 * against the database again, and builds the page from there. Nothing bound here means the database does it all.
 */
interface Engine
{
    /** It's connected, its index is built and it isn't resting after a failure. */
    public function ready(): bool;

    /**
     * The matches of each, best (or newest) first, all in one request; null when it couldn't answer, and the database does
     * it instead.
     *
     * @return non-empty-list<Found>|null
     */
    public function find(Asked $first, Asked ...$more): ?array;

    /** The site has an engine, answering or not: members get the filters that come with it. */
    public function connected(): bool;
}
