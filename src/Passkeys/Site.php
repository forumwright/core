<?php

namespace Forumwright\Passkeys;

use Forumwright\Settings\Settings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * The address passkeys belong to. Only APP_URL counts, never what a request says its host is. www.example.com makes them for
 * example.com, so both work; every other name is used whole, so forum.example.com never makes one for example.com, unless
 * its owner says so (FW_PASSKEYS). Answers are taken from this site's own address either way.
 */
final class Site
{
    /** The owner's switch, in the admin under Who gets in. Off until they turn it on. */
    public const OFFERED = 'passkeys.offered';

    /** May anybody make a new one? Those there are work either way: whoever has one may have nothing else beside their password. */
    public static function offered(): bool
    {
        return self::id() !== null && app(Settings::class)->get(self::OFFERED, false) === true;
    }

    /** For the console, which is in English: what somebody without a second step can make here now. */
    public static function whatToSetUp(): string
    {
        return 'an authenticator app'.(self::offered() ? ' or a passkey' : '');
    }

    /** FW_PASSKEYS=off, the emergency brake: none is made and none is looked at, whatever the switch says. */
    public static function stopped(): bool
    {
        $said = config('forumwright.passkeys');

        return $said === false || strtolower(trim((string) $said, " \t.")) === 'off';
    }

    /** Null where browsers don't allow passkeys: plain http, or an IP address. (localhost is fine without https.) Or stopped. */
    public static function id(): ?string
    {
        $own = self::own();
        if ($own === null || self::stopped()) { // Laravel reads "false" in .env as false
            return null;
        }
        $said = trim((string) config('forumwright.passkeys'));
        if ($said === '') {
            return $own;
        }
        $name = self::ascii(rtrim($said, '.'));
        if ($name === $own || (str_contains($name, '.') && str_ends_with($own, '.'.$name))) {
            return $name;
        }
        if (Cache::add('passkeys.not_a_parent:'.$own, 1, now()->addDay())) {
            Log::warning('FW_PASSKEYS is ignored: it has to be "off", '.$own.', or a name that '.$own.' is part of.', ['is' => $said]);
        }

        return $own;
    }

    /** Passkeys work on every address of this name too, and stay when the site moves within it. Null: only on this one. */
    public static function wide(): ?string
    {
        $id = self::id();

        return $id === self::own() ? null : $id;
    }

    private static function own(): ?string
    {
        [$scheme, $host] = self::address();
        if ($host === '' || filter_var($host, FILTER_VALIDATE_IP) !== false || (! str_contains($host, '.') && $host !== 'localhost')) {
            return null;
        }
        if ($scheme !== 'https' && $host !== 'localhost' && ! str_ends_with($host, '.localhost')) {
            return null;
        }

        return self::bare($host);
    }

    /** @return list<string> where an answer may come from, written as browsers do: with and without www, no usual port */
    public static function origins(): array
    {
        $id = self::own(); // never the parent: another site of that name can't answer here
        if ($id === null || self::id() === null) {
            return [];
        }
        [$scheme, $host, $port] = self::address();
        $hosts = array_unique([$host, $id, ...(str_contains($id, '.') ? ['www.'.$id] : [])]);
        $end = $port === null || $port === ['http' => 80, 'https' => 443][$scheme] ? '' : ':'.$port;

        return array_values(array_map(fn (string $h) => $scheme.'://'.$h.$end, $hosts));
    }

    /** @return array{'http'|'https', string, int|null} the name in lower case, and as xn-- when it has letters such as ü */
    private static function address(): array
    {
        $url = parse_url((string) config('app.url'));
        $url = is_array($url) ? $url : [];

        return [strtolower($url['scheme'] ?? '') === 'https' ? 'https' : 'http', trim(self::ascii($url['host'] ?? ''), '[]'), $url['port'] ?? null];
    }

    private static function ascii(string $host): string
    {
        return strtolower(preg_match('/[^\x00-\x7F]/', $host) === 1 ? (string) idn_to_ascii(mb_strtolower($host), IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46) : $host);
    }

    private static function bare(string $host): string
    {
        $rest = str_starts_with($host, 'www.') ? substr($host, 4) : $host;

        return str_contains($rest, '.') ? $rest : $host;
    }
}
