<?php

namespace Forumwright\Menu;

use Forumwright\Links\SafeFetcher;
use Forumwright\Pages\OwnAddress;
use Forumwright\Support\SiteAddress;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * The pages of the website beside this community, so the menu builder's search finds them by name: the one it names
 * (FW_SITE_URL), and the ones where built pages have an address of their own. What's there is read from the website's sitemap,
 * only while somebody adds a link, and kept for a few minutes. A page of the site never asks.
 */
final class Website
{
    /** @var int seconds: a page that was just made is here soon, and a website that doesn't answer isn't asked again and again */
    private const KEPT = 600;

    private const MOST = 300;

    public function __construct(private readonly SafeFetcher $fetcher, private readonly OwnAddress $own) {}

    /** @return list<string> https://example.com */
    public function sites(): array
    {
        $named = rtrim((string) config('forumwright.site_url'), '/');
        $sites = array_map(OwnAddress::origin(...), [...($named === '' ? [] : [$named]), ...array_keys($this->own->all())]);

        return array_slice(array_values(array_unique(array_filter($sites, fn (string $s): bool => ! SiteAddress::isOwn($s)))), 0, 3);
    }

    /** @return list<array{name: string, url: string}> */
    public function pages(): array
    {
        $there = array_filter(array_map(fn (string $place): ?string => Places::find($place, null)['url'] ?? null, Places::ON_WEBSITE)); // these have an entry of their own, by name
        $pages = [];
        foreach ($this->sites() as $site) {
            foreach (Cache::remember('fw.menu.website.'.md5($site), self::KEPT, fn (): array => $this->read($site)) as $url) {
                in_array($url, $there, true) || $pages[] = ['name' => self::name($url), 'url' => $url];
            }
        }

        return $pages;
    }

    /** @return list<string> addresses on this site and nowhere else */
    private function read(string $site): array
    {
        $until = microtime(true) + 6; // somebody waits
        $host = fn (string $url): string => (string) preg_replace('~^www\.~i', '', strtolower((string) parse_url($url, PHP_URL_HOST)));
        $urls = [];
        $maps = [$site.'/sitemap.xml'];
        for ($n = 0; $n < 5 && isset($maps[$n]) && count($urls) < self::MOST; $n++) {
            $body = (string) ($this->fetcher->get($maps[$n], 'xml', 1_000_000, until: $until)['body'] ?? '');
            preg_match_all('~<loc>\s*(?:<!\[CDATA\[)?\s*([^<\]\s]+)~i', $body, $found);
            $found = array_values(array_filter(array_map(fn (string $u): string => html_entity_decode($u, ENT_QUOTES | ENT_XML1), $found[1]), fn (string $u): bool => preg_match('~^https?://~i', $u) === 1 && $host($u) === $host($site) && strlen($u) <= 500));
            str_contains($body, '<sitemapindex') ? array_push($maps, ...$found) : array_push($urls, ...$found);
        }

        return array_slice(array_values(array_unique($urls)), 0, self::MOST);
    }

    /** What a page is called when only its address is known: "example.com/docs/first-steps" is "First steps". */
    public static function name(string $url): string
    {
        $path = trim((string) parse_url($url, PHP_URL_PATH), '/');
        $last = (string) preg_replace('~\.[a-z]{2,5}$~i', '', rawurldecode(basename($path)));

        return $last === '' ? (string) parse_url($url, PHP_URL_HOST) : Str::ucfirst(trim((string) preg_replace('/[-_\s]+/', ' ', mb_scrub($last))));
    }
}
