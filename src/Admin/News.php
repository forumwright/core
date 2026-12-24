<?php

namespace Forumwright\Admin;

use Forumwright\Links\SafeFetcher;
use Illuminate\Support\Facades\Cache;

/**
 * News from Forumwright on every admin's dashboard: the community's Announcements feed, fetched hourly by the
 * scheduler (never while a page loads), kept when a fetch fails.
 */
final class News
{
    public const KEY = 'forumwright:news';

    public function __construct(private readonly SafeFetcher $fetcher) {}

    /** @return array{items: list<array{title: string, url: string, summary: string, date: ?string}>, at: ?int} */
    public function get(): array
    {
        $n = Cache::get(self::KEY);
        if (! is_array($n)) {
            // Nothing yet (a new install): fetch once in the background.
            if (Cache::add(self::KEY.':queued', 1, 900)) {
                dispatch(static fn () => app(self::class)->refresh());
            }

            return ['items' => [], 'at' => null];
        }

        return $n;
    }

    public function refresh(): bool
    {
        $url = (string) config('forumwright.news_url', 'https://community.forumwright.com/t/announcements/feed');
        $res = $url === '' ? null : $this->fetcher->get($url, 'json', 262144);
        $feed = $res ? json_decode($res['body'], true) : null;
        if (! is_array($feed) || ! is_array($feed['items'] ?? null)) {
            return false;
        }
        $items = [];
        foreach (array_slice($feed['items'], 0, 6) as $i) {
            $link = is_array($i) ? (string) ($i['url'] ?? '') : '';
            if (! str_starts_with($link, 'https://') && ! str_starts_with($link, 'http://')) {
                continue;
            }
            $items[] = ['title' => mb_substr((string) ($i['title'] ?? ''), 0, 160), 'url' => $link,
                'summary' => mb_substr((string) ($i['summary'] ?? ''), 0, 280), 'date' => is_string($i['date_published'] ?? null) ? $i['date_published'] : null];
        }
        Cache::forever(self::KEY, ['items' => $items, 'at' => time()]);

        return true;
    }
}
