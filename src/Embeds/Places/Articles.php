<?php

namespace Forumwright\Embeds\Places;

use Forumwright\Content\InlineImages;
use Forumwright\Embeds\Place;
use Forumwright\Knowledge\Articles as Rules;
use Forumwright\Models\KbArticle;
use Forumwright\Models\User;

/** An article of the knowledge base. */
final class Articles implements Place
{
    public function __construct(private readonly Rules $rules) {}

    public function key(string $path, string $part): ?string
    {
        return preg_match('~^kb/(\d{1,18})(?:-[a-z0-9-]*)?$~', $path, $m) ? $m[1] : null;
    }

    public function open(array $keys, ?User $reader): array
    {
        return $this->rules->readable($reader)->whereIn('id', array_map(intval(...), $keys))->get(['id', 'section_id', 'title', 'summary', 'body', 'minutes', 'changed_at', 'published_at'])
            ->mapWithKeys(fn (KbArticle $a): array => [(string) $a->id => ['forumwright::embeds.article', [
                'article' => $a, 'section' => $this->rules->sections()->get($a->section_id),
                'picture' => preg_match('~<img src="([^"]+)"~', (string) $a->body, $m) && preg_match(InlineImages::SRC, $m[1]) ? $m[1] : null,
            ]]])->all();
    }
}
