<?php

namespace Forumwright\Search;

use Forumwright\Models\User;

/**
 * The knowledge base, as search sees it. Bind it, and search finds articles beside posts: through a search engine if the
 * site has one ("a12" is an article, "k3" the section it's in), through search() below if it doesn't.
 *
 * Whoever keeps the articles fires ArticlesChanged when what readers get changes. Permission is never part of an index:
 * a section that opens or closes needs no event.
 */
interface ArticleSource
{
    /** @return list<string> the sections this viewer may read: "k3" */
    public function places(?User $viewer): array;

    /**
     * The sections that come last for this question: "k3". It's about order only, so it may name one they can't read.
     *
     * @param  string  $q  as typed
     * @return list<string>
     */
    public function last(string $q): array;

    /**
     * Of these, the ones this viewer may read right now. Nothing an engine says is shown, or counted, without this.
     *
     * @param  list<int>  $ids
     * @return list<int>
     */
    public function readable(array $ids, ?User $viewer): array;

    /**
     * The database's own search. Search::fullText() and fullTextScore() write the condition for both databases.
     *
     * @param  list<string>  $terms  every one must match, as a word or the start of one
     * @param  list<string>  $last  from last(): what's in these comes after everything else
     * @return list<int> best first, only what this viewer may read
     */
    public function search(array $terms, ?User $viewer, int $limit, array $last = []): array;

    /**
     * The same with any of the terms instead of all: AnyWord::rank() cuts their endings and gives the order.
     *
     * @param  list<string>  $terms  from AnyWord::terms()
     * @param  list<string>  $without  sections to leave out: "k3"
     * @return list<int> best first, only what this viewer may read
     */
    public function searchAny(array $terms, ?User $viewer, int $limit, array $without = []): array;

    /**
     * For an index: these, as published. One that isn't (any more) is left out. Never a draft.
     *
     * @param  list<int>  $ids
     * @return list<array{id: int, place: string, author: int, at: int, title: string, body: string}>
     */
    public function documents(array $ids): array;

    /** @return list<int> every published one by number, a batch at a time */
    public function after(int $id, int $limit): array;

    public function count(): int;
}
