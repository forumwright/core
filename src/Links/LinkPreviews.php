<?php

namespace Forumwright\Links;

use DOMDocument;
use DOMXPath;
use Forumwright\Groups\PostImages;
use Forumwright\Members\Pictures;
use Forumwright\Support\SiteAddress;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Link previews. When a post or reply is saved, its first few outside links are queued; a background job fetches
 * each page once (SafeFetcher: never inside our network) and keeps its title, words and picture. The picture is
 * re-encoded and served from here, so readers never load anything from the other site. Showing a page costs one
 * query for every post on it (prime), and nothing is ever fetched while a page is shown.
 */
final class LinkPreviews
{
    public const LINKS_PER_BODY = 3;

    public const RETRY_AFTER_HOURS = 24;

    public const MAX_ATTEMPTS = 3;

    /** @var array<string, object|null> url hash → ready preview (or null) for this request */
    private array $ready = [];

    public function __construct(private readonly SafeFetcher $fetcher) {}

    /** @return list<string> the first few outside links in a body, in order */
    public static function urls(string $html): array
    {
        preg_match_all('~<a href="(https?://[^"]+)" rel="nofollow ugc noopener noreferrer"~i', $html, $m);
        $urls = [];
        foreach ($m[1] as $raw) {
            $url = self::normalise(html_entity_decode($raw, ENT_QUOTES | ENT_HTML5));
            // Never one of our own pages: who may open it can change, and a stored title would stay.
            if ($url !== null && ! SiteAddress::isOwn($url) && ! in_array($url, $urls, true)) {
                $urls[] = $url;
            }
            if (count($urls) === self::LINKS_PER_BODY) {
                break;
            }
        }

        return $urls;
    }

    public static function hash(string $url): string
    {
        return hash('sha256', $url);
    }

    /** After a post or reply is saved: queue the links nobody has fetched yet (or that failed a while ago). */
    public function queue(string $html): void
    {
        $urls = self::urls($html);
        if ($urls === []) {
            return;
        }
        $hashes = array_map(self::hash(...), $urls);
        $known = DB::table('link_previews')->whereIn('url_hash', $hashes)->get(['id', 'url_hash', 'status', 'attempts', 'fetched_at'])->keyBy('url_hash');
        foreach ($urls as $i => $url) {
            $row = $known->get($hashes[$i]);
            if ($row === null) {
                DB::table('link_previews')->insertOrIgnore(['url_hash' => $hashes[$i], 'url' => $url, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
                $id = DB::table('link_previews')->where('url_hash', $hashes[$i])->value('id');
            } elseif ($row->status === 'failed' && $row->attempts < self::MAX_ATTEMPTS && $row->fetched_at < now()->subHours(self::RETRY_AFTER_HOURS)) {
                $id = $row->id;
            } else {
                continue;
            }
            if ($id !== null) {
                FetchLinkPreview::dispatch((int) $id);
            }
        }
    }

    /** Fetch one page (the background job). */
    public function fetch(int $id): void
    {
        $row = DB::table('link_previews')->where('id', $id)->first();
        if ($row === null || $row->status === 'ready' || $row->status === 'none') {
            return;
        }
        $update = ['attempts' => $row->attempts + 1, 'fetched_at' => now(), 'updated_at' => now()];
        $page = $this->fetcher->get((string) $row->url, 'html', 600_000);
        if ($page === null) {
            DB::table('link_previews')->where('id', $id)->update($update + ['status' => 'failed']);

            return;
        }
        $facts = self::parse($page['body'], $page['url']);
        if ($facts['title'] === null || SiteAddress::isOwn($page['url'])) { // nothing to say, or a short link that led back here
            DB::table('link_previews')->where('id', $id)->update($update + ['status' => 'none']);

            return;
        }
        $picture = $facts['image'] !== null ? $this->picture($facts['image']) : null;
        DB::table('link_previews')->where('id', $id)->update($update + [
            'status' => 'ready',
            'title' => $facts['title'],
            'description' => $facts['description'],
            'site_name' => $facts['site_name'],
        ] + ($picture ?? []));
    }

    /**
     * What a page says about itself: Open Graph first, then Twitter cards, then the plain title and description.
     *
     * @return array{title: ?string, description: ?string, site_name: ?string, image: ?string}
     */
    public static function parse(string $html, string $url): array
    {
        $doc = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">'.substr($html, 0, 600_000), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $x = new DOMXPath($doc);
        $meta = function (array $keys) use ($x): ?string {
            foreach ($keys as $key) {
                $n = $x->query('//meta[@property="'.$key.'" or @name="'.$key.'"]/@content')->item(0);
                $v = $n !== null ? self::text((string) $n->nodeValue) : '';
                if ($v !== '') {
                    return $v;
                }
            }

            return null;
        };
        $titleTag = $x->query('//title')->item(0);
        $title = $meta(['og:title', 'twitter:title']) ?? ($titleTag !== null ? self::text((string) $titleTag->textContent) : null);
        $image = $meta(['og:image:secure_url', 'og:image', 'og:image:url', 'twitter:image', 'twitter:image:src']);
        $host = (string) parse_url($url, PHP_URL_HOST);

        return [
            'title' => $title === null || $title === '' ? null : Str::limit($title, 195, '…'),
            'description' => ($d = $meta(['og:description', 'twitter:description', 'description'])) !== null ? Str::limit($d, 295, '…') : null,
            'site_name' => Str::limit($meta(['og:site_name']) ?? (string) preg_replace('~^www\.~', '', $host), 78, '…'),
            'image' => $image !== null ? SafeFetcher::resolve($url, $image) : null,
        ];
    }

    /**
     * Before a page of posts is shown: one query for all their previews.
     *
     * @param  iterable<string>  $bodies
     */
    public function prime(iterable $bodies): void
    {
        $hashes = [];
        foreach ($bodies as $body) {
            foreach (self::urls((string) $body) as $url) {
                $h = self::hash($url);
                if (! array_key_exists($h, $this->ready)) {
                    $hashes[$h] = true;
                }
            }
        }
        if ($hashes === []) {
            return;
        }
        $rows = DB::table('link_previews')->whereIn('url_hash', array_keys($hashes))->where('status', 'ready')->get()->keyBy('url_hash');
        foreach (array_keys($hashes) as $h) {
            $this->ready[$h] = $rows->get($h);
        }
    }

    /** The preview to show under a body: its first outside link that has one. */
    public function card(string $body): ?object
    {
        $urls = self::urls($body);
        if ($urls === []) {
            return null;
        }
        $this->prime([$body]);
        foreach ($urls as $url) {
            if (($row = $this->ready[self::hash($url)] ?? null) !== null) {
                return $row;
            }
        }

        return null;
    }

    public static function imageUrl(object $row): ?string
    {
        return $row->image_path !== null ? '/lp/'.$row->id.'/'.$row->image_token : null;
    }

    /** @return array{image_path: string, image_token: string, image_width: int, image_height: int}|null */
    private function picture(string $url): ?array
    {
        $got = $this->fetcher->get($url, 'image', 5_000_000);
        if ($got === null) {
            return null;
        }
        $tmp = tempnam(sys_get_temp_dir(), 'fwlp');
        if ($tmp === false) {
            return null;
        }
        try {
            file_put_contents($tmp, $got['body']);
            $img = PostImages::encode(new UploadedFile($tmp, 'preview', $got['type'], null, true), 'image', 1200);
            if ($img['width'] < 120 || $img['height'] < 60) {
                return null; // an icon, not a picture
            }
            $path = 'previews/'.Str::lower(Str::random(24)).'.'.$img['ext'];
            Pictures::keep('local', $path, $img['bytes'], 'image');

            return ['image_path' => $path, 'image_token' => Str::random(24), 'image_width' => $img['width'], 'image_height' => $img['height']];
        } catch (Throwable) {
            return null;
        } finally {
            @unlink($tmp);
        }
    }

    private static function normalise(string $url): ?string
    {
        $url = (string) preg_replace('~#.*$~', '', trim($url));

        return strlen($url) > 2000 || ! preg_match('~^https?://[^/\s]+~i', $url) ? null : $url;
    }

    private static function text(string $s): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s)));
    }
}
