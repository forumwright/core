<?php

namespace Forumwright\Extensions;

use Forumwright\Settings\Settings;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Where bought or private extensions come from, besides Packagist: Composer repositories the owner added. Each one may only
 * deliver the vendor names the owner gave it, and nobody else may deliver those. Its key is stored encrypted, goes only to
 * that very server, and is never written into a set, a job or a message.
 *
 * @phpstan-type Source array{id: string, url: string, vendors: list<string>, user: string, key: string}
 */
final class Sources
{
    private const KEY = 'extensions.sources';

    /** Names no other source may deliver: ours. */
    private const OURS = ['forumwright', 'laravel', 'livewire', 'filament', 'symfony', 'composer'];

    public function __construct(private readonly Settings $settings) {}

    /** @return list<Source> */
    public function all(): array
    {
        $all = $this->settings->get(self::KEY, []);

        /** @var list<Source> */
        return is_array($all) ? array_values($all) : [];
    }

    /** @throws Refused with what to change */
    public function add(string $url, string $vendors, string $user, string $key, ?string $instead = null): void
    {
        $url = rtrim(trim($url), '/');
        $url = (string) preg_replace('~/packages\.json$~', '', $url);
        $parts = parse_url($url);
        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' && ! app()->environment('local', 'testing') || ! isset($parts['host']) || isset($parts['user']) || isset($parts['query']) || isset($parts['fragment'])) {
            throw new Refused('The address has to begin with https:// and have no name, key or question mark in it.');
        }
        $others = array_values(array_filter($this->all(), fn (array $s) => $s['id'] !== $instead));
        $names = array_values(array_unique(array_filter(preg_split('/[\s,]+/', strtolower($vendors)) ?: [])));
        foreach ($names as $name) {
            if (! preg_match('/^[a-z0-9]([_.-]?[a-z0-9]+)*$/D', $name)) {
                throw new Refused('“'.mb_substr($name, 0, 60).'” isn’t a vendor name. It’s the part before the slash: for northlight/badges it’s northlight.');
            }
            if (in_array($name, self::OURS, true)) {
                throw new Refused('“'.$name.'” can’t come from another source.');
            }
            foreach ($others as $other) {
                if (in_array($name, $other['vendors'], true)) {
                    throw new Refused('“'.$name.'” comes from '.parse_url($other['url'], PHP_URL_HOST).' already.');
                }
            }
        }
        if ($names === [] || count($names) > 20) {
            throw new Refused('Which vendor names does it have? For northlight/badges it’s northlight.');
        }
        $source = ['id' => bin2hex(random_bytes(6)), 'url' => $url, 'vendors' => $names, 'user' => trim($user) ?: 'token', 'key' => $key === '' ? '' : Crypt::encryptString($key)];
        try {
            $answer = $this->http($source)->get($url.'/packages.json');
        } catch (Throwable) {
            throw new Refused(parse_url($url, PHP_URL_HOST).' doesn’t answer.');
        }
        if (in_array($answer->status(), [401, 403], true)) {
            throw new Refused(parse_url($url, PHP_URL_HOST).' doesn’t accept that key.');
        }
        if (! $answer->ok() || ! is_array($list = $answer->json()) || ! (isset($list['packages']) || isset($list['metadata-url']))) {
            throw new Refused('There’s no list of packages at that address.');
        }
        if (is_string($next = $list['metadata-url'] ?? null) && ! str_starts_with($next, '/') && ! self::safe($next)) {
            throw new Refused(self::unsafe($next));
        }
        $this->settings->set(self::KEY, [...$others, $source]);
    }

    public function remove(string $id): void
    {
        $this->settings->set(self::KEY, array_values(array_filter($this->all(), fn (array $s) => $s['id'] !== $id)));
    }

    /** @return Source|null the one that delivers this package */
    public function of(string $package): ?array
    {
        $vendor = explode('/', $package)[0];
        foreach ($this->all() as $source) {
            if (in_array($vendor, $source['vendors'], true)) {
                return $source;
            }
        }

        return null;
    }

    /** @return list<array<string, mixed>> for a set's composer.json: addresses and names, never a key */
    public function repositories(): array
    {
        $fixed = array_values((array) config('forumwright.extension_sources', []));
        $own = [];
        $names = [];
        foreach ($this->all() as $s) {
            if (! $this->readable($s)) {
                $names = [...$names, ...array_map(fn (string $v) => $v.'/*', $s['vendors'])]; // left out, but nobody else may deliver them

                continue;
            }
            $only = array_map(fn (string $v) => $v.'/*', $s['vendors']);
            $own[] = ['type' => 'composer', 'url' => $s['url'], 'only' => $only];
            $names = [...$names, ...$only];
        }
        if ($names === [] || in_array(['packagist.org' => false], $fixed, true)) {
            return [...$own, ...$fixed];
        }

        // Someone else on Packagist can take a name that's only private: it's never looked for there.
        return [...$own, ...$fixed, ['type' => 'composer', 'url' => 'https://repo.packagist.org', 'exclude' => $names], ['packagist.org' => false]];
    }

    /**
     * Whether its key can still be used here. It can't after this site's APP_KEY changed.
     *
     * @param  Source  $source
     */
    public function readable(array $source): bool
    {
        return $source['key'] === '' || $this->key($source) !== '';
    }

    /**
     * Before a change: what comes from a source whose key can't be read would only fail with somebody else's words.
     *
     * @param  list<string>  $packages
     */
    public function check(array $packages): void
    {
        foreach ($packages as $package) {
            if (($source = $this->of($package)) !== null && ! $this->readable($source)) {
                throw new Refused('The key for '.parse_url($source['url'], PHP_URL_HOST).' can’t be read anymore, and '.$package.' comes from there. Enter the key again under “This server”.');
            }
        }
    }

    /** What Composer reads from its surroundings, so no file holds it. */
    public function auth(): string
    {
        $basic = [];
        foreach ($this->all() as $s) {
            if (($key = $this->key($s)) !== '') {
                $basic[self::server($s['url'])] = ['username' => $s['user'], 'password' => $key];
            }
        }

        return (string) json_encode(['http-basic' => (object) $basic]);
    }

    /** https, or this very machine. */
    public static function safe(string $url): bool
    {
        return str_starts_with($url, 'https://') || preg_match('~^http://127\.0\.0\.1(:\d+)?/~', $url) === 1;
    }

    private static function unsafe(string $url): string
    {
        return parse_url($url, PHP_URL_HOST).' is only offered without https. Anyone on the way could read or change what it says, so we don’t go there. Whoever runs that source can fix it.';
    }

    /**
     * A request that has the key when it goes to that source, and only then. The address can come from the source's own answer:
     * nothing is asked for without https, here or on another server.
     *
     * @throws Refused
     */
    public function request(string $url): PendingRequest
    {
        if (! self::safe($url)) {
            throw new Refused(self::unsafe($url));
        }
        foreach ($this->all() as $s) {
            if (self::server($s['url']) === self::server($url)) {
                return $this->http($s);
            }
        }

        return Http::withUserAgent('Forumwright');
    }

    /** @param Source $source */
    private function http(array $source): PendingRequest
    {
        $http = Http::withUserAgent('Forumwright')->timeout(15)->connectTimeout(5);
        $key = $this->key($source);

        return $key === '' ? $http : $http->withBasicAuth($source['user'], $key);
    }

    /** @param Source $source */
    private function key(array $source): string
    {
        try {
            return $source['key'] === '' ? '' : Crypt::decryptString($source['key']);
        } catch (DecryptException) {
            return ''; // this site's APP_KEY changed: the source then says that it doesn't accept us
        }
    }

    private static function server(string $url): string
    {
        $p = (array) parse_url($url);

        return ($p['host'] ?? '').(isset($p['port']) ? ':'.$p['port'] : '');
    }
}
