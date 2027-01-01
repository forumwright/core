<?php

namespace Forumwright\Links;

use Illuminate\Support\Facades\Http;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Throwable;

/**
 * Fetches a page, picture or ActivityPub document from another site, without ever reaching inside our own network.
 * Only http(s) on the usual ports; every address the name resolves to must be public, and the connection is pinned to
 * the address that was checked (a name can't be changed to point inside between the check and the fetch); each
 * redirect is checked again; small time and size limits; no proxy, no cookies.
 */
final class SafeFetcher
{
    public const MAX_REDIRECTS = 3;

    /** Ranges PHP's own private/reserved flags don't cover, or that can wrap a private address. */
    private const BLOCKED = [
        '0.0.0.0/8', '100.64.0.0/10', '192.0.0.0/24', '192.0.2.0/24', '198.18.0.0/15', '198.51.100.0/24',
        '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4', '255.255.255.255/32',
        '::/128', '::1/128', '::ffff:0:0/96', '64:ff9b::/96', '64:ff9b:1::/48', 'fec0::/10', '100::/64', '2001:db8::/32', '2002::/16',
        'fc00::/7', 'fe80::/10', 'ff00::/8',
    ];

    /** @var (callable(string): list<string>)|null for tests: resolve a host name without DNS */
    public static $resolver = null;

    /**
     * @param  string  $accept  'html', 'image', 'activity' (an ActivityPub document), 'json' or 'xml'
     * @param  (callable(string): array<string, string>)|null  $sign  extra headers for each hop (a fresh HTTP signature)
     * @param  float|null  $until  somebody's waiting: nothing is waited for beyond this moment (microtime), except looking up a name: PHP has no limit for that
     * @return array{url: string, type: string, body: string}|null null when it can't or mustn't be fetched
     */
    public function get(string $url, string $accept, int $maxBytes, ?callable $sign = null, ?float $until = null): ?array
    {
        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            if ($until !== null && $until - microtime(true) < .2) {
                return null;
            }
            $target = self::check($url);
            if ($target === null) {
                return null;
            }
            [$host, $port, $ip] = $target;
            $left = $until === null ? 6 : min(6, $until - microtime(true));
            if ($left < .1) {
                return null;
            }
            // Received bytes go to a temporary sink; past the limit the download stops (a page's head, all we
            // read, comes first). The headers are kept as soon as they arrive, so a cut-off page still has them.
            $sink = fopen('php://temp', 'w+');
            $head = null;
            $cut = false;
            try {
                $response = Http::withOptions([
                    'allow_redirects' => false,
                    'proxy' => '',
                    'sink' => $sink,
                    // Connect to the checked address whatever name curl ends up using (CONNECT_TO, not RESOLVE).
                    'curl' => [CURLOPT_CONNECT_TO => ['::'.(str_contains($ip, ':') ? '['.$ip.']' : $ip).':'.$port]],
                    // Compressed bodies would get past the size limit (it counts bytes received): ask for none.
                    'decode_content' => false,
                    'on_headers' => function (ResponseInterface $r) use (&$head) {
                        $head = $r;
                    },
                    'progress' => function ($total, $received) use ($maxBytes, &$cut) {
                        if ($received > $maxBytes) {
                            $cut = true;
                            throw new RuntimeException('Over the size limit.');
                        }
                    },
                ])->withHeaders(($sign ? $sign($url) : []) + [
                    'User-Agent' => 'Mozilla/5.0 (compatible; Forumwright)',
                    'Accept-Encoding' => 'identity',
                    'Accept' => match ($accept) {
                        'image' => 'image/avif,image/webp,image/png,image/jpeg,image/gif;q=0.8',
                        'activity' => 'application/activity+json, application/ld+json; profile="https://www.w3.org/ns/activitystreams"',
                        'json' => 'application/feed+json, application/json',
                        'xml' => 'application/xml, text/xml',
                        default => 'text/html,application/xhtml+xml;q=0.9',
                    },
                ])->connectTimeout(min(3, $left))->timeout($left)->get($url);
                $status = $response->status();
                $location = $response->header('Location');
                $type = $response->header('Content-Type');
                $encodingHeader = $response->header('Content-Encoding');
                $body = $response->body();
            } catch (Throwable) {
                if (! $cut || $head === null || $accept !== 'html' || ! is_resource($sink)) {
                    return null; // a cut-off picture or document is a broken one
                }
                $status = $head->getStatusCode();
                $location = $head->getHeaderLine('Location');
                $type = $head->getHeaderLine('Content-Type');
                $encodingHeader = $head->getHeaderLine('Content-Encoding');
                rewind($sink);
                $body = (string) stream_get_contents($sink, $maxBytes);
            } finally {
                if (is_resource($sink)) {
                    fclose($sink);
                }
            }
            if ($status >= 300 && $status < 400 && $location !== '') {
                $url = self::resolve($url, $location);
                if ($url === null) {
                    return null;
                }

                continue;
            }
            $type = strtolower(trim(explode(';', $type)[0]));
            $encoding = strtolower(trim($encodingHeader));
            if ($encoding !== '' && $encoding !== 'identity') {
                return null; // compressed anyway: refuse rather than unpack something of any size
            }
            $wanted = match ($accept) {
                'image' => str_starts_with($type, 'image/'),
                'activity' => in_array($type, ['application/activity+json', 'application/ld+json', 'application/json'], true),
                'json' => in_array($type, ['application/feed+json', 'application/json'], true),
                'xml' => in_array($type, ['application/xml', 'text/xml'], true),
                default => in_array($type, ['text/html', 'application/xhtml+xml'], true),
            };
            if ($status !== 200 || ! $wanted || ($accept !== 'html' && strlen($body) > $maxBytes)) {
                return null;
            }

            return ['url' => $url, 'type' => $type, 'body' => substr($body, 0, $maxBytes)];
        }

        return null;
    }

    /**
     * What Guzzle needs to call this address and nothing else: connected to the address that was checked, no redirect
     * followed, no proxy. Null when it mustn't be called.
     *
     * @param  list<string>|null  $known  where its host is, for a request that has no time to look it up: checked all the same
     * @return array{allow_redirects: false, proxy: '', curl: array<int, list<string>>}|null
     */
    public static function options(string $url, ?array $known = null): ?array
    {
        $target = self::check($url, $known);
        if ($target === null) {
            return null;
        }
        [, $port, $ip] = $target;

        // CONNECT_TO, not RESOLVE: it holds whatever name curl ends up using.
        return ['allow_redirects' => false, 'proxy' => '', 'curl' => [CURLOPT_CONNECT_TO => ['::'.(str_contains($ip, ':') ? '['.$ip.']' : $ip).':'.$port]]];
    }

    /**
     * @param  list<string>|null  $known  see options()
     * @return array{0: string, 1: int, 2: string}|null host, port and the checked public address to connect to
     */
    public static function check(string $url, ?array $known = null): ?array
    {
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        // "name." is the same name to DNS but a different one to curl's pin: refuse it.
        if (str_ends_with($host, '.')) {
            return null;
        }
        if (! in_array($scheme, ['http', 'https'], true) || $host === '' || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }
        $port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
        if (! in_array($port, [80, 443], true)) {
            return null;
        }
        $literal = trim($host, '[]');
        $ips = filter_var($literal, FILTER_VALIDATE_IP) !== false ? [$literal] : ($known ?? self::lookup($host));
        if ($ips === []) {
            return null;
        }
        foreach ($ips as $ip) {
            if (! self::isPublic($ip)) {
                return null; // one inside address is enough to refuse: the name could switch to it
            }
        }

        return [$host, $port, $ips[0]];
    }

    public static function isPublic(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }
        $bin = inet_pton($ip);
        foreach (self::BLOCKED as $cidr) {
            [$net, $bits] = explode('/', $cidr);
            $netBin = inet_pton($net);
            if ($bin === false || $netBin === false || strlen($netBin) !== strlen($bin)) {
                continue;
            }
            $bytes = intdiv((int) $bits, 8);
            $rest = (int) $bits % 8;
            if (substr($bin, 0, $bytes) !== substr($netBin, 0, $bytes)) {
                continue;
            }
            if ($rest === 0 || ((ord($bin[$bytes]) ^ ord($netBin[$bytes])) & (0xFF << (8 - $rest)) & 0xFF) === 0) {
                return false;
            }
        }

        return true;
    }

    /** An address relative to the page it was found on (a redirect, a picture), or null when it isn't http(s). */
    public static function resolve(string $base, string $relative): ?string
    {
        $relative = trim($relative);
        if ($relative === '' || str_starts_with($relative, 'data:')) {
            return null;
        }
        if (preg_match('~^https?://~i', $relative)) {
            return $relative;
        }
        $b = parse_url($base);
        if (! isset($b['scheme'], $b['host'])) {
            return null;
        }
        $origin = $b['scheme'].'://'.$b['host'].(isset($b['port']) ? ':'.$b['port'] : '');
        if (str_starts_with($relative, '//')) {
            return $b['scheme'].':'.$relative;
        }
        if (str_starts_with($relative, '/')) {
            return $origin.$relative;
        }
        $dir = preg_replace('~/[^/]*$~', '/', $b['path'] ?? '/');

        return $origin.($dir === '' ? '/' : $dir).$relative;
    }

    /** @return list<string> */
    public static function lookup(string $host): array
    {
        if (self::$resolver !== null) {
            return (self::$resolver)($host);
        }
        $ips = [];
        foreach (@dns_get_record($host, DNS_A | DNS_AAAA) ?: [] as $r) {
            $ip = $r['ip'] ?? $r['ipv6'] ?? null;
            if (is_string($ip)) {
                $ips[] = $ip;
            }
        }

        // IPv4 first: many containers and hosts have no IPv6 route out.
        usort($ips, fn (string $a, string $b) => str_contains($a, ':') <=> str_contains($b, ':'));

        return array_values(array_unique($ips));
    }

    /**
     * POST to another server (an ActivityPub inbox), with the same guard: http(s), usual ports, a public address
     * pinned for the connection, no redirects followed, short timeouts. Returns the status, 0 when refused or failed.
     *
     * @param  array<string, string>  $headers
     */
    public function post(string $url, string $body, array $headers): int
    {
        $options = self::options($url);
        if ($options === null) {
            return 0;
        }
        try {
            return Http::withOptions($options)->withHeaders($headers + ['User-Agent' => 'Mozilla/5.0 (compatible; Forumwright)'])
                ->withBody($body, $headers['Content-Type'] ?? 'application/activity+json')
                ->connectTimeout(4)->timeout(12)->post($url)->status();
        } catch (Throwable) {
            return 0;
        }
    }
}
