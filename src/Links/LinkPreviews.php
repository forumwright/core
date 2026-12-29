<?php

namespace Forumwright\Links;

use DOMDocument;
use DOMXPath;
use Forumwright\Embeds\Sites;
use Forumwright\Groups\PostImages;
use Forumwright\Members\Pictures;
use Forumwright\Support\SiteAddress;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Link previews. When a post or reply is saved, its first few outside links are queued; a background job fetches
 * each page (SafeFetcher: never inside our network) and keeps its title, words and picture. The picture is
 * re-encoded and served from here, so readers never load anything from the other site. Showing a page costs one
 * query for every post on it (prime), and nothing is ever fetched while a page is shown.
 */
final class LinkPreviews
{
    /** As many as a post can open up (Embeds::MOST). */
    public const LINKS_PER_BODY = 5;

    public const RETRY_AFTER_HOURS = 24;

    public const MAX_ATTEMPTS = 3;

    /** While somebody reads it: a page's own numbers are looked at again after an hour, its title and picture after a month. */
    public const NUMBERS_EVERY_MINUTES = 60;

    public const PAGE_EVERY_DAYS = 30;

    /**
     * While somebody writes: so long for one look, and so many of them for a member in a minute.
     * Only looking up a name can take longer, when its name server is silent: 5 seconds measured in our Docker image, 10 on
     * Ubuntu, and nothing in PHP shortens it. That's why no more than NOW_AT_ONCE run on the whole site.
     */
    public const NOW_SECONDS = 3;

    public const NOW_AT_ONCE = 2;

    public const NOW_PER_MINUTE = 6;

    /** Links in old and imported posts, for the whole site. */
    public const UNSEEN_PER_MINUTE = 5;

    /** Services whose pages show what's in them once: the look would be the only one. */
    private const ONE_LOOK = ['onetimesecret.com', 'eu.onetimesecret.com', 'us.onetimesecret.com', 'pwpush.com', 'privnote.com', 'yopass.se', 'cryptgeon.org', 'password.link', 'scrt.link', '1ty.me', 'transfer.pw', 'send.vis.ee'];

    /** At most so many of them because of one page view. */
    public const LOOKS_PER_VIEW = 3;

    /** @var array<string, object|null> url hash → ready preview (or null) for this request */
    private array $ready = [];

    /** @var array<string, string> hash => address: links in posts somebody's reading that nobody ever looked at */
    private array $unseen = [];

    public function __construct(private readonly SafeFetcher $fetcher, private readonly Sites $sites) {}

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
        $this->getInLine(self::urls($html));
    }

    /**
     * An address meant for one person: a password reset, an invitation, a file with a key in its link. In a private message
     * nobody but them should open it, and some work only once.
     */
    public static function personal(string $url): bool
    {
        return preg_match('~[?&;][^=&]*(?:token|key|code|sig|auth|invit|reset|secret|pass|otp|expire|pwd|hash|ticket|session)[^=&]*=~i', $url) === 1
            || preg_match('~/(?=[^/?#]*\d)(?=[^/?#]*[a-z])[A-Za-z0-9_=.-]{24,}(?:[/?#]|$)~i', (string) preg_replace('~/[a-z0-9]+(?:-[a-z0-9]+){3,}(?=[/?#]|$)~', '/', $url)) === 1
            || preg_match('~/(?:reset|invite|invitation|join|verify|confirm|unsubscribe|magic|login|activate|secret|share)(?:[-_][^/?#]*)?(?:[/?#]|$)~i', $url) === 1
            || in_array(self::host($url), self::ONE_LOOK, true);
    }

    /** @return array{name: ?string, host: string} what a page calls itself, when that says more than its host */
    public static function from(object $page): array
    {
        $host = self::host((string) $page->url);
        $name = trim((string) $page->site_name);

        // "YouTube · youtube.com" says it twice: a name that is one of the host's own parts is left out.
        $said = $name === '' || preg_replace('~^www\.~', '', mb_strtolower($name)) === $host
            || in_array((string) preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($name)), array_map(fn (string $part): string => str_replace('-', '', $part), explode('.', $host)), true);

        return ['name' => $said ? null : $name, 'host' => $host];
    }

    /** @param list<string> $urls */
    public function getInLine(array $urls): void
    {
        $urls = array_values(array_filter($urls, fn (string $url): bool => ! $this->sites->never($url)));
        if ($urls === []) {
            return;
        }
        $hashes = array_map(self::hash(...), $urls);
        $known = DB::table('link_previews')->whereIn('url_hash', $hashes)->get(['id', 'url_hash', 'status', 'attempts', 'fetched_at', 'page_at'])->keyBy('url_hash');
        foreach ($urls as $i => $url) {
            $row = $known->get($hashes[$i]);
            if ($row === null) {
                $id = $this->row($url, $hashes[$i]);
            } elseif (self::worthAnother($row)) {
                $id = $row->id;
            } elseif (in_array($row->status, ['none', 'failed'], true) && $row->fetched_at < now()->subDays(self::PAGE_EVERY_DAYS)->toDateTimeString()) {
                $id = $row->id; // it had nothing to show, or was away: a month later that may be different
                DB::table('link_previews')->where('id', $id)->update(['status' => 'pending', 'attempts' => 0]);
            } else {
                continue;
            }
            if ($id !== null) {
                FetchLinkPreview::dispatch((int) $id);
            }
        }
    }

    private function row(string $url, string $hash): int
    {
        DB::table('link_previews')->insertOrIgnore(['url_hash' => $hash, 'url' => $url, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);

        return (int) DB::table('link_previews')->where('url_hash', $hash)->value('id');
    }

    /** Never answered yet (its job may have got lost; one that's still in line isn't doubled), failed a day ago, or read in a hurry. */
    private static function worthAnother(object $row): bool
    {
        return $row->status === 'pending' || ($row->status === 'ready' && $row->page_at === null)
            || ($row->status === 'failed' && $row->attempts < self::MAX_ATTEMPTS && $row->fetched_at < now()->subHours(self::RETRY_AFTER_HOURS)->toDateTimeString());
    }

    /**
     * While somebody writes: what's known about these pages, and one look at the first that nobody has read yet. Only for the
     * editor's own request, never while a page is being shown.
     *
     * @param  list<string>  $urls
     * @return array<string, string> address => ready, none (nothing to show), next (ask again) or later (once it's posted)
     */
    public function lookNow(array $urls, int $member): array
    {
        $until = microtime(true) + self::NOW_SECONDS;
        $said = $hashes = [];
        foreach ($urls as $url) {
            $clean = self::normalise($url);
            $said[$url] = 'none';
            if ($clean !== null && ! SiteAddress::isOwn($clean) && ! $this->sites->never($clean)) {
                $hashes[$url] = self::hash($clean);
            }
        }
        $known = DB::table('link_previews')->whereIn('url_hash', array_values($hashes))->pluck('status', 'url_hash');
        $looked = false;
        foreach ($hashes as $url => $hash) {
            $state = $known[$hash] ?? 'pending';
            if ($state !== 'pending') {
                $said[$url] = $state === 'ready' ? 'ready' : 'none';
            } elseif ($looked) {
                $said[$url] = 'next';
            } elseif (Cache::has('fw-link-now:'.$hash)
                || ! RateLimiter::attempt('fw-link-now:'.$member, self::NOW_PER_MINUTE, fn () => true, 60)
                || ! RateLimiter::attempt('forumwright-link-previews', 30, fn () => true, 60)) {
                $said[$url] = 'later';
            } else {
                Cache::put('fw-link-now:'.$hash, true, 600); // one that's slow isn't tried with every word somebody writes
                $looked = true;
                $said[$url] = $this->inTurn(fn (): string => $this->inAHurry((string) self::normalise($url), $hash, $until));
            }
        }

        return $said;
    }

    /** @param callable(): string $look */
    private function inTurn(callable $look): string
    {
        foreach (range(1, self::NOW_AT_ONCE) as $place) {
            $lock = Cache::lock('fw-link-now-place:'.$place, 15);
            if ($lock->get()) {
                try {
                    return $look();
                } finally {
                    $lock->release();
                }
            }
        }

        return 'later';
    }

    private function inAHurry(string $url, string $hash, float $until): string
    {
        $found = $this->look($url, $until);
        if ($found === null) {
            return 'later'; // the job tries again, with more time, once it's posted
        }
        $picture = $found['picture_missing'] ?? false;
        unset($found['picture_missing']);
        DB::table('link_previews')->where('id', $this->row($url, $hash))->where('status', 'pending')->update(($found === []
            ? ['status' => 'none'] : ['status' => 'ready', 'page_at' => $picture ? null : now()] + $found) + ['fetched_at' => now(), 'updated_at' => now()]);

        return $found === [] ? 'none' : 'ready';
    }

    /** The host an address leads to, as it's typed by machines: "bbc.co.uk", and letters that only look like others as xn--. */
    public static function host(string $url): string
    {
        $host = (string) preg_replace('~^www\.~', '', mb_strtolower((string) parse_url($url, PHP_URL_HOST)));
        if (preg_match('/[^\x21-\x7E]/', $host)) {
            $plain = function_exists('idn_to_ascii') ? idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46) : false;
            $host = $plain !== false ? $plain : rawurlencode($host);
        }

        return $host;
    }

    /** Fetch one page (the background job). */
    public function fetch(int $id): void
    {
        $row = DB::table('link_previews')->where('id', $id)->first();
        if ($row === null || $row->status === 'none') {
            return;
        }
        if ($row->status === 'ready') {
            match (self::due($row)) {
                'numbers' => $this->numbers($row),
                'page' => $this->again($row),
                default => null,
            };

            return;
        }
        $update = ['attempts' => $row->attempts + 1, 'fetched_at' => now(), 'updated_at' => now()];
        $found = $this->look((string) $row->url);
        DB::table('link_previews')->where('id', $id)->update(match ($found) {
            null => ['status' => 'failed'] + $update,
            [] => ['status' => 'none'] + $update,
            default => ['status' => 'ready', 'attempts' => 0, 'page_at' => now()] + $found + $update,
        });
    }

    /**
     * Read a page and what it says about itself elsewhere.
     *
     * @param  float|null  $until  somebody's waiting: what isn't there by then is left out (`picture_missing`)
     * @return array<string, mixed>|null the columns to save; nothing in it: it has nothing to say; null: it didn't answer
     */
    private function look(string $url, ?float $until = null): ?array
    {
        $said = $page = null;
        if (($at = OEmbed::instead($url)) === null) {
            $page = $this->fetcher->get($url, 'html', 600_000, until: $until);
            if ($page === null) {
                return null;
            }
            if (SiteAddress::isOwn($page['url']) || $this->sites->never($page['url'])) {
                return []; // a short link that led back here, or to a site that never gets a card
            }
            $facts = self::parse($page['body'], $page['url']);
            $at = $facts['oembed'];
        }
        if ($at !== null && ! SiteAddress::isOwn($at)) {
            $got = $this->fetcher->get($at, 'json', 50_000, until: $until);
            $said = $got === null ? null : OEmbed::read($got['body'], $got['url']);
        }
        if ($page === null && $said === null) {
            return null;
        }
        $title = $facts['title'] ?? $said['title'] ?? null;
        if ($title === null) {
            return [];
        }
        $picture = null;
        $images = isset($facts['image']) ? [$facts['image']] : $said['images'] ?? [];
        foreach ($images as $image) {
            $picture ??= $this->picture($image, $until);
        }

        return [
            'title' => $title,
            'description' => $facts['description'] ?? $said['by'] ?? null,
            'site_name' => $facts['site_name'] ?? $said['site_name'] ?? (string) preg_replace('~^www\.~', '', (string) parse_url($url, PHP_URL_HOST)),
            'numbers' => $said['numbers'] ?? null,
            'numbers_url' => isset($said['numbers']) ? $at : null,
        ] + ($picture ?? []) + ($until !== null && $images !== [] && $picture === null ? ['picture_missing' => true] : []);
    }

    /** What to look at again, if anything: a page a month after the last time, its numbers after an hour. */
    private static function due(object $row): ?string
    {
        return match (true) {
            $row->page_at === null || $row->page_at < now()->subDays(self::PAGE_EVERY_DAYS)->toDateTimeString() => 'page',
            $row->numbers_url !== null && $row->fetched_at < now()->subMinutes(self::NUMBERS_EVERY_MINUTES)->toDateTimeString() => 'numbers',
            default => null,
        };
    }

    /** Only the small file with the numbers. When it doesn't answer, the old ones stay, and the card says how old they are. */
    private function numbers(object $row): void
    {
        $got = $this->fetcher->get((string) $row->numbers_url, 'json', 50_000);
        $said = $got === null ? null : OEmbed::read($got['body'], $got['url']);
        // Tried again in an hour, whatever came. The time of the numbers moves only when there are new ones.
        $old = json_decode((string) $row->numbers, true);
        $kept = is_array($old) ? json_encode(['as_of' => $old['as_of'] ?? Carbon::parse($row->fetched_at, 'UTC')->toIso8601String()] + $old, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
        DB::table('link_previews')->where('id', $row->id)->update([
            'numbers' => $said === null ? $kept : $said['numbers'], 'fetched_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** The whole page once more. It keeps its card while it doesn't answer, three days in a row; then it's gone and only the link is left. */
    private function again(object $row): void
    {
        $found = $this->look((string) $row->url);
        $attempts = $row->attempts + 1;
        $gone = $found === [] || ($found === null && $attempts >= self::MAX_ATTEMPTS);
        DB::table('link_previews')->where('id', $row->id)->update(match (true) {
            $gone => ['status' => 'none', 'numbers' => null, 'numbers_url' => null, 'image_path' => null, 'image_token' => null, 'image_width' => null, 'image_height' => null],
            $found === null => ['attempts' => $attempts, 'page_at' => now()->subDays(self::PAGE_EVERY_DAYS - 1)],
            default => ['attempts' => 0, 'page_at' => now(), 'fetched_at' => now()] + $found,
        } + ['updated_at' => now()]);
        if ($row->image_path !== null && ($gone || isset($found['image_path']))) {
            Storage::disk('local')->delete((string) $row->image_path);
        }
    }

    /**
     * Somebody is reading a post with these: after the answer has gone out, the ones that are due get in line.
     *
     * @param  iterable<object>  $rows
     */
    private function lookAgain(iterable $rows): void
    {
        $due = [];
        foreach ($rows as $row) {
            if (count($due) < self::LOOKS_PER_VIEW && self::due($row) !== null) {
                $due[] = (int) $row->id;
            }
        }
        if ($due !== [] && self::canWait()) {
            defer(function () use ($due): void {
                foreach ($due as $id) {
                    // One reader puts it in line, not each one until it's done.
                    if (Cache::add('fw-link-look:'.$id, true, self::NUMBERS_EVERY_MINUTES * 60)) {
                        FetchLinkPreview::dispatch($id);
                    }
                }
            });
        }
    }

    /**
     * What a page says about itself: Open Graph first, then Twitter cards, then the plain title and description.
     *
     * @return array{title: ?string, description: ?string, site_name: ?string, image: ?string, oembed: ?string}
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
        // Pages that call themselves adult get no picture.
        if (preg_match('/^(?:adult|mature|restricted|18\+|RTA-5042-1996-1400-1577-RTA)$/i', (string) $meta(['rating', 'og:restrictions:age']))) {
            $image = null;
        }
        $own = $x->query('//link[@type="application/json+oembed"]/@href')->item(0);

        return [
            'title' => $title === null || $title === '' ? null : Str::limit($title, 195, '…'),
            'description' => ($d = $meta(['og:description', 'twitter:description', 'description'])) !== null ? Str::limit($d, 295, '…') : null,
            'site_name' => ($s = $meta(['og:site_name'])) !== null ? Str::limit($s, 78, '…') : null,
            'image' => $image !== null ? SafeFetcher::resolve($url, $image) : null,
            'oembed' => $own !== null ? SafeFetcher::resolve($url, (string) $own->nodeValue) : null,
        ];
    }

    /**
     * Before a page of posts is shown: one query for all their previews.
     *
     * @param  iterable<string>  $urls
     */
    public function prime(iterable $urls): void
    {
        $hashes = [];
        foreach ($urls as $url) {
            $h = self::hash(self::normalise($url) ?? '');
            if (! array_key_exists($h, $this->ready)) {
                $hashes[$h] = true;
            }
        }
        if ($hashes === []) {
            return;
        }
        $rows = DB::table('link_previews')->whereIn('url_hash', array_keys($hashes))->get()->keyBy('url_hash');
        foreach (array_keys($hashes) as $h) {
            $this->ready[$h] = $rows->get($h);
        }
        $this->lookAgain($rows->where('status', 'ready'));
    }

    /** What we know about a page, or null. Ask prime() first, with everything that's on the page. */
    public function ready(string $url): ?object
    {
        $url = self::normalise($url);

        $row = $url === null || $this->sites->never($url) ? null : $this->ready[self::hash($url)] ?? null;

        return $row?->status === 'ready' ? $row : null;
    }

    /**
     * Somebody is reading a post with this link, and nobody ever looked at the page: an old post, an imported one, or its job got
     * lost. After the answer has gone out it gets in line, a few a minute for the whole site.
     */
    public function neverSeen(string $url): void
    {
        $url = self::normalise($url);
        $hash = $url === null ? '' : self::hash($url);
        if ($url === null || SiteAddress::isOwn($url) || $this->sites->never($url) || ! array_key_exists($hash, $this->ready)) {
            return;
        }
        $row = $this->ready[$hash];
        if ($row !== null && ($row->status !== 'pending' || $row->updated_at > now()->subHour()->toDateTimeString())) {
            return;
        }
        $first = $this->unseen === [];
        $this->unseen[$hash] = $url;
        if ($first && self::canWait()) {
            defer(function (): void {
                foreach (array_slice($this->unseen, 0, self::LOOKS_PER_VIEW, true) as $hash => $url) {
                    if (! RateLimiter::attempt('fw-link-unseen', self::UNSEEN_PER_MINUTE, fn () => true, 60)) {
                        return;
                    }
                    $id = $this->row($url, $hash);
                    DB::table('link_previews')->where('id', $id)->where('status', 'pending')->update(['updated_at' => now()]);
                    FetchLinkPreview::dispatch($id);
                }
            });
        }
    }

    /** Whether there's a line to wait in. Without one, pages would be fetched at the end of the reader's own request. */
    private static function canWait(): bool
    {
        return ! in_array(config('queue.connections.'.config('queue.default').'.driver'), ['sync', 'null', 'deferred', null], true);
    }

    public static function imageUrl(object $row): ?string
    {
        return $row->image_path !== null ? '/lp/'.$row->id.'/'.$row->image_token : null;
    }

    /** @return array{image_path: string, image_token: string, image_width: int, image_height: int}|null */
    private function picture(string $url, ?float $until = null): ?array
    {
        $got = $this->fetcher->get($url, 'image', 5_000_000, until: $until);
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

        // A backslash: PHP reads "https://evil.example\@bank.example/" as bank.example, a browser goes to evil.example.
        return strlen($url) > 2000 || str_contains($url, '\\') || ! preg_match('~^https?://[^/\s]+~i', $url) ? null : $url;
    }

    private static function text(string $s): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s)));
    }
}
