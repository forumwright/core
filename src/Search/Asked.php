<?php

namespace Forumwright\Search;

/** One question for a search engine. Who is asking is part of it: the places they may read, and who they muted. */
final readonly class Asked
{
    /**
     * @param  list<string>  $terms  every one must match, as a word or the start of one
     * @param  list<string>  $places  where to look: "g12" is a group, "t5" a main tag. Never empty.
     * @param  array<string, list<string>>  $muted  Mutes::of(): person, thread, tag
     * @param  bool  $loose  forgive typing mistakes
     * @param  bool  $any  one of the terms is enough: best first, a rare word counting for more than a common one
     * @param  list<string>  $names  Search::names(): a text that has one of them as it was typed counts for more
     */
    public function __construct(
        public array $terms,
        public array $places,
        public Filters $filters,
        public array $muted = [],
        public string $sort = 'best',
        public int $limit = 1000,
        public bool $loose = false,
        public bool $any = false,
        public array $names = [],
    ) {}

    public function loosely(): self
    {
        return new self($this->terms, $this->places, $this->filters, $this->muted, $this->sort, $this->limit, true, $this->any, $this->names);
    }

    public function any(): self
    {
        return new self($this->terms, $this->places, $this->filters, $this->muted, $this->sort, $this->limit, $this->loose, true, $this->names);
    }
}
