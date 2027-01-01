<?php

namespace Forumwright\Support;

use Closure;
use DateTimeInterface;
use Forumwright\Pages\OwnAddress;
use Illuminate\Routing\UrlGenerator;
use Illuminate\Support\Facades\URL;

/**
 * The site's own address, APP_URL. A page builds its links from the address it was asked for, which is right for whoever
 * asked. What goes to somebody else, or is kept, is built here instead: emails, background jobs, other networks, and
 * answers that may be cached.
 */
final class SiteAddress
{
    /** @var list<array{?string, ?string}> */
    private static array $before = [];

    public static function root(): string
    {
        $url = rtrim(trim((string) config('app.url')), '/');
        if ($url !== '' && ! str_contains($url, '://')) {
            $url = 'http://'.$url;
        }
        $local = fn (string $host): bool => in_array($host, ['', 'localhost', '127.0.0.1', '[::1]'], true) || str_ends_with($host, '.localhost');

        // Nobody has set it, and this is somebody's own computer: the address they use, with its port. Not when that one is a page's own.
        return $local((string) parse_url($url, PHP_URL_HOST)) && $local(request()->getHost()) && app(OwnAddress::class)->asked(request()) === null ? request()->root() : ($url ?: 'http://localhost');
    }

    /** Whether a full address is on this site, with or without "www." or a dot at its end, and however it's written. */
    public static function isOwn(string $url): bool
    {
        $host = fn (string $u): string => (string) preg_replace('~^www\.~', '', rtrim(strtolower((string) parse_url($u, PHP_URL_HOST)), '.'));

        return $host($url) !== '' && $host($url) === $host(self::root());
    }

    /**
     * An address somebody else sends people back to (a payment page). A page builds it from the address it was asked
     * for, and anybody can ask by any name: one that isn't this site's becomes the same page at the site's own address.
     */
    public static function own(string $url): string
    {
        return self::isOwn($url) ? $url : self::root().preg_replace('~^[a-z][a-z0-9+.-]*://[^/?#]*~i', '', $url);
    }

    /**
     * Every link made in here is on the site's own address.
     *
     * @template T
     *
     * @param  Closure(): T  $make
     * @return T
     */
    public static function during(Closure $make): mixed
    {
        self::start();
        try {
            return $make();
        } finally {
            self::stop();
        }
    }

    /** A signed link. The signature leaves the address out: behind some proxies the site sees another one than people type. */
    public static function signed(string $route, mixed $parameters, ?DateTimeInterface $until = null): string
    {
        return self::during(function () use ($route, $parameters, $until): string {
            $url = route($route, (array) $parameters + ($until === null ? [] : ['expires' => $until->getTimestamp()]));
            $signature = hash_hmac('sha256', substr($url, strlen(self::root())), (string) config('app.key'));

            return $url.(str_contains($url, '?') ? '&' : '?').'signature='.$signature;
        });
    }

    /** Is the admin somewhere else than APP_URL says? Without http or https: the site can't always tell which. */
    public static function differs(): bool
    {
        $bare = fn (string $url): string => (string) preg_replace('~^https?://~i', '', $url);

        return strcasecmp($bare(self::root()), $bare(request()->root())) !== 0;
    }

    public static function start(): void
    {
        $url = URL::getFacadeRoot();
        self::$before[] = (fn (): array => [$this->forcedRoot, $this->forceScheme])->call($url);
        self::use($url, self::root(), (string) parse_url(self::root(), PHP_URL_SCHEME));
    }

    public static function stop(): void
    {
        if (self::$before !== []) {
            [$root, $scheme] = array_pop(self::$before);
            self::use(URL::getFacadeRoot(), $root, $scheme === null ? null : substr($scheme, 0, -3));
        }
    }

    private static function use(UrlGenerator $url, ?string $root, ?string $scheme): void
    {
        $url->useOrigin($root);
        $url->forceScheme($scheme);
    }
}
