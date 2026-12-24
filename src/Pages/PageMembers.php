<?php

namespace Forumwright\Pages;

use Forumwright\Models\Page;
use Forumwright\Models\PageVersion;

/**
 * Takes a member who erased their account out of built pages: a card or a quote with their name on it goes whole,
 * from the draft, what's published, how it was drawn and the versions kept.
 */
final class PageMembers
{
    public static function forget(int $id): void
    {
        // Few pages, and only when someone erases their account: looked through as text, then read properly.
        $named = '%"member":'.$id.'%';
        foreach (Page::query()->where(fn ($q) => $q->where('blocks', 'like', $named)->orWhere('live', 'like', $named)->orWhere('drawn', 'like', $named))->pluck('id') as $page) {
            $p = Page::query()->find($page);
            if ($p === null) {
                continue;
            }
            $clean = ['blocks' => self::without($p->blocks, $id), 'live' => self::without($p->live, $id), 'drawn' => self::without($p->drawn, $id)];
            if ($clean !== $p->only(['blocks', 'live', 'drawn'])) {
                // A new revision: an editor open right now can't save them back in.
                $p->forceFill($clean + ['rev' => $p->rev + 1, 'version' => $p->version + 1])->save();
            }
        }
        foreach (PageVersion::query()->where('live', 'like', $named)->pluck('id') as $version) {
            $v = PageVersion::query()->find($version);
            $v?->forceFill(['live' => self::without($v->live, $id)])->save();
        }
    }

    /** Every list without its entries that name them, however deep. */
    private static function without(mixed $in, int $id): mixed
    {
        if (! is_array($in)) {
            return $in;
        }
        $list = array_is_list($in);
        $out = [];
        foreach ($in as $k => $v) {
            if (is_array($v) && $list && ($v['member'] ?? null) === $id) {
                continue;
            }
            $out[$k] = self::without($v, $id);
        }

        return $list ? array_values($out) : $out;
    }
}
