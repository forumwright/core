<?php

namespace Forumwright\Embeds\Places;

use Forumwright\Embeds\Place;
use Forumwright\Models\Page;
use Forumwright\Models\PagePicture;
use Forumwright\Models\User;
use Forumwright\Pages\Pages;

/** A page somebody built for this site. */
final class BuiltPages implements Place
{
    public function __construct(private readonly Pages $pages) {}

    /** Only what is one: any other word is some other address of the site. */
    public function key(string $path, string $part): ?string
    {
        $id = preg_match('~^[a-z0-9][a-z0-9-]{0,79}$~', $path) ? ($this->pages->index()['map'][$path] ?? null) : null;

        return $id === null ? null : (string) $id;
    }

    public function open(array $keys, ?User $reader): array
    {
        $pages = Page::query()->whereIn('id', array_map(intval(...), $keys))->whereNotNull('published_at')->get()
            ->filter(fn (Page $p): bool => $this->pages->mayOpen($p, $reader));
        $pictures = $pages->isEmpty() ? collect() : PagePicture::query()->whereIn('id', $pages->pluck('share_picture')->filter())->get()->keyBy('id');

        return $pages->mapWithKeys(fn (Page $p): array => [(string) $p->id => ['forumwright::embeds.built', [
            'page' => $p, 'picture' => ($pic = $pictures->get($p->share_picture)) === null ? null : (array_values($pic->urls())[0] ?? null),
        ]]])->all();
    }
}
