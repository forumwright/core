<?php

namespace Forumwright\Pages;

use Forumwright\Models\Page;
use Forumwright\Models\User;
use Illuminate\Support\Str;

/** The finished home page every community can start from: a draft, one click from being published. */
final class Starters
{
    public function __construct(private readonly Pages $pages, private readonly BlockRegistry $registry) {}

    /** The site's home page, made as a draft the first time someone looks for it. */
    public function home(User $by): Page
    {
        return Page::query()->where('kind', Page::HOME)->first() ?? $this->pages->create($by, Page::HOME, __('forumwright::pages.home_page'), $this->blocks([
            ['welcome'], ['numbers'], ['discussions'], ['groups', 'tone' => 'soft'], ['picture-text'], ['waiting', 'tone' => 'dark'], ['people'], ['questions'], ['join'],
        ]));
    }

    /** A new page (Pro), as a draft: one of the finished ones, or an empty one. */
    public function page(User $by, ?string $key): Page
    {
        $f = $this->registry->finishedPages()[$key ?? ''] ?? ['title' => __('forumwright::pages.new_page'), 'slug' => null, 'look' => null, 'blocks' => []];

        return $this->pages->create($by, 'page', $f['title'], $this->blocks($f['blocks']), $f['look'], $f['slug']);
    }

    /**
     * New blocks with what each starts with, and what's given instead.
     *
     * @param  list<array<int|string, mixed>>  $of  [type, layout?, tone?, design?, who?, c?]
     * @return list<array<string, mixed>>
     */
    public function blocks(array $of): array
    {
        return array_map(fn (array $b): array => ['id' => $b['id'] ?? Str::lower(Str::random(8)), 'type' => $b[0], 'c' => ($b['c'] ?? []) + ($this->registry->get($b[0])?->starter() ?? []), 'design' => array_key_exists('design', $b) ? $b['design'] : $this->registry->get($b[0])?->dressed()] + $b, $of);
    }
}
