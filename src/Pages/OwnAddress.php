<?php

namespace Forumwright\Pages;

use Forumwright\Access\AccessResolver;
use Forumwright\Access\AuditLog;
use Forumwright\Here\Addresses;
use Forumwright\Models\Page;
use Forumwright\Models\Role;
use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Forumwright\Support\Pro;
use Forumwright\Support\SiteAddress;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Built pages on another address: https://example.com, beside a community at community.example.com, and https://example.com/about behind it.
 * Which one is where is a setting, so a request for any other address costs nothing. Only an owner gives a page one, and only
 * an owner publishes it or takes it down. Pro; without it the page stays where it is.
 */
final class OwnAddress
{
    /** @var string a setting: array<string, int>, whole addresses (https://example.com, https://example.com/about) and the page that answers there */
    public const KEY = 'pages.own_addresses';

    /** @var string a setting: array<string, int>, where a page behind an address stood before: people and search engines still come there */
    private const WERE = 'pages.own_were';

    /** What may stand behind an address: one piece, as in the community's own addresses. */
    private const BEHIND = '~^/[a-z0-9](?:[a-z0-9-]{0,78}[a-z0-9])?$~';

    /** @var string a setting: array<string, string>, an origin and the whole address of that site's own privacy page */
    private const PRIVACY = 'pages.own_privacy';

    public function __construct(private readonly Settings $settings, private readonly AccessResolver $access, private readonly AuditLog $log, private readonly Pro $pro) {}

    /** @return array<string, int> */
    public function all(): array
    {
        return array_filter((array) $this->settings->get(self::KEY, []), fn (mixed $id, int|string $at): bool => is_int($id) && self::whole($at), ARRAY_FILTER_USE_BOTH);
    }

    /** https://example.com, of an address on it. */
    public static function origin(string $address): string
    {
        return (string) preg_replace('~^(https?://[^/]+).*$~', '$1', $address);
    }

    private static function whole(int|string $at): bool
    {
        $origin = self::origin((string) $at);
        $behind = substr((string) $at, strlen($origin));

        return Addresses::origin($origin) === $origin && ($behind === '' || preg_match(self::BEHIND, $behind) === 1);
    }

    /** The page at this path of an address, or null. */
    public function at(string $origin, string $path): ?int
    {
        return $this->all()[$origin.($path === '/' ? '' : $path)] ?? null;
    }

    /** The page that stood at this path before. It may be somewhere else now, or gone. */
    public function was(string $origin, string $path): ?int
    {
        return ((array) $this->settings->get(self::WERE, []))[$origin.$path] ?? null;
    }

    /** Where this page is: https://example.com or https://example.com/about, without a slash at its end. */
    public function of(int $page): ?string
    {
        return array_search($page, $this->all(), true) ?: null;
    }

    /** The address this request is for, when a page has it. By its host alone: behind some proxies nobody knows it's https. */
    public function asked(Request $request): ?string
    {
        foreach (array_keys($this->all()) as $at) {
            $origin = self::origin($at);
            if (strcasecmp((string) preg_replace('~^https?://~', '', $origin), $request->getHttpHost()) === 0) {
                return $origin;
            }
        }

        return null;
    }

    /** With "www." where the owner typed it without, or the other way around: the address they typed. Never the community's own. */
    public function meant(Request $request): ?string
    {
        $bare = fn (string $host): string => (string) preg_replace('~^www\.~i', '', $host);
        $asked = $request->getHttpHost();
        if (SiteAddress::isOwn('https://'.$asked)) {
            return null;
        }
        foreach (array_keys($this->all()) as $at) {
            $origin = self::origin($at);
            if (strcasecmp($bare((string) preg_replace('~^https?://~', '', $origin)), $bare($asked)) === 0) {
                return $origin;
            }
        }

        return null;
    }

    public function may(User $by): bool
    {
        return $this->access->rolesFor($by)->contains(fn (Role $r): bool => $r->grants_all);
    }

    /** The privacy page of the site this address belongs to, when its owner says it has one. Otherwise the footer leads to the community's. */
    public function privacy(string $origin): ?string
    {
        $there = ((array) $this->settings->get(self::PRIVACY, []))[$origin] ?? null;

        return is_string($there) && str_starts_with($there, $origin.'/') ? $there : null;
    }

    /**
     * What an owner typed: "example.com" is enough, or "example.com/about". Empty takes the address away.
     *
     * @param  string|null  $privacy  "/privacy", or the whole address on the same site; empty: the community's. Null leaves it as it is.
     */
    public function give(Page $page, User $by, string $typed, ?string $privacy = null): void
    {
        if (! $this->may($by)) {
            throw new AuthorizationException;
        }
        $all = $this->all();
        $typed = trim($typed);
        $had = $this->of($page->id);
        if ($typed === '') {
            if ($had !== null) {
                $this->save(array_diff_key($all, [$had => 1]), $page, $by, null);
            }

            return;
        }
        $no = fn (string $why): ValidationException => ValidationException::withMessages(['address' => __('forumwright::pages.own_'.$why)]);
        $typed = rtrim(str_contains($typed, '://') ? $typed : 'https://'.$typed, '/');
        $host = (string) parse_url($typed, PHP_URL_HOST);
        $plain = preg_match('/^[\x21-\x7e]+$/', $host) === 1 ? $host : (string) idn_to_ascii($host); // "münchen.example", as browsers send it
        $behind = (string) preg_replace('~^[a-z]+://[^/?#]*~i', '', $typed); // "/about", and whatever else was typed there
        $typed = substr($typed, 0, strlen($typed) - strlen($behind));
        $origin = preg_match('/^(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+[a-z0-9-]*[a-z][a-z0-9-]*$/i', $plain) === 1 ? Addresses::origin(str_replace($host, $plain, $typed)) : null;
        $origin ?? throw $no('bad');
        if ($behind !== '' && (preg_match(self::BEHIND, $behind) !== 1 || file_exists(public_path($behind)) || in_array($behind, ['/build', '/storage', '/index'], true))) {
            throw $no('behind');
        }
        if (! $this->pro->has(Pages::PRO) || $page->isHome() || ! $page->isLive() || $page->audience !== 'everyone') {
            throw $no('which');
        }
        if (SiteAddress::isOwn($origin)) {
            throw $no('here');
        }
        $at = $origin.$behind;
        if (($all[$at] ?? $page->id) !== $page->id) {
            throw $no('taken');
        }
        $there = $privacy === null ? $this->privacy($origin) : $this->onSite($origin, $privacy);
        if ($had !== $at) {
            $this->save([$at => $page->id] + array_filter($all, fn (int $id): bool => $id !== $page->id), $page, $by, $at);
        }
        if ($there !== $this->privacy($origin)) {
            $this->lead($origin, $there);
            $this->log->record($by, 'page.privacy', 'page', $page->id, ['title' => $page->title, 'address' => $there ?? route('forumwright.privacy')]);
        }
    }

    /** A page that's deleted leaves its address. */
    public function forget(int $page): void
    {
        if (($at = $this->of($page)) !== null) {
            $this->set(array_diff_key($this->all(), [$at => 1]));
        }
    }

    /** The address of a page on this site and nowhere else, or null when nothing was typed. */
    private function onSite(string $origin, string $typed): ?string
    {
        $typed = trim($typed);
        if ($typed === '') {
            return null;
        }
        $path = str_starts_with($typed, '/') && ! str_starts_with($typed, '//') ? $typed : null;
        if ($path === null) {
            $whole = str_contains($typed, '://') ? $typed : 'https://'.$typed;
            $path = strncasecmp($whole, $origin.'/', strlen($origin) + 1) === 0 ? substr($whole, strlen($origin)) : '/';
        }
        // Letters, numbers and what else an address is made of; nothing after a "?", and never the front page itself, which is this page.
        if (preg_match('~^/(?!/)[A-Za-z0-9._\~%/-]{1,200}(?:#[A-Za-z0-9._-]{1,80})?$~', $path) !== 1) {
            throw ValidationException::withMessages(['privacy' => __('forumwright::pages.own_privacy_bad', ['site' => (string) preg_replace('~^https?://~', '', $origin)])]);
        }

        return $origin.$path;
    }

    private function lead(string $origin, ?string $there): void
    {
        $was = (array) $this->settings->get(self::PRIVACY, []);
        $now = ($there === null ? [] : [$origin => $there]) + array_diff_key($was, [$origin => 1]);
        if ($now !== $was) {
            $now === [] ? $this->settings->forget(self::PRIVACY) : $this->settings->set(self::PRIVACY, $now);
        }
    }

    /** @param array<string, int> $all */
    private function save(array $all, Page $page, User $by, ?string $at): void
    {
        $this->set($all);
        $this->log->record($by, $at === null ? 'page.address_gone' : 'page.address', 'page', $page->id, ['title' => $page->title] + ($at === null ? [] : ['address' => $at]));
    }

    /** @param array<string, int> $all */
    private function set(array $all): void
    {
        $left = array_filter(array_diff_key($this->all(), $all), fn (string $at): bool => $at !== self::origin($at), ARRAY_FILTER_USE_KEY);
        $were = (array) $this->settings->get(self::WERE, []);
        $now = array_slice(array_diff_key($left + $were, $all), 0, 200, true);
        if ($now !== $were) {
            $this->settings->set(self::WERE, $now);
        }
        $this->settings->set(self::KEY, $all);
        // The privacy page of a site that has no page of ours anymore.
        $sites = array_flip(array_map(self::origin(...), array_keys($all)));
        foreach (array_keys(array_diff_key((array) $this->settings->get(self::PRIVACY, []), $sites)) as $gone) {
            $this->lead((string) $gone, null);
        }
        app(Renderer::class)->forget(); // links to a built page name its address
    }
}
