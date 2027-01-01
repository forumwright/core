<?php

namespace Forumwright\Here;

use Forumwright\Pages\OwnAddress;
use Forumwright\Settings\Settings;
use Forumwright\Support\SiteAddress;

/** The other addresses that show a page of this community, connected by the owner: with a page of their own there, or by name. Only they may ask who is there. */
final class Addresses
{
    /** @var string a setting: list<string> of whole origins, https://example.com */
    public const KEY = 'pages.addresses';

    public function __construct(private readonly Settings $settings) {}

    /** @return list<string> */
    public function all(): array
    {
        return array_values(array_unique(array_filter(array_map(self::origin(...), [...(array) $this->settings->get(self::KEY, []), ...array_map(OwnAddress::origin(...), array_map(strval(...), array_keys((array) $this->settings->get(OwnAddress::KEY, []))))]))));
    }

    /** As a browser writes it: scheme, host and a port that isn't the usual one. Null when it isn't one, or not https. */
    public static function origin(mixed $url): ?string
    {
        $p = is_string($url) ? parse_url(trim($url)) : false;
        if (! is_array($p) || ! isset($p['scheme'], $p['host']) || array_diff_key($p, ['scheme' => 1, 'host' => 1, 'port' => 1]) !== []) {
            return null;
        }
        [$scheme, $host] = [strtolower($p['scheme']), strtolower($p['host'])];
        if ($scheme !== 'https' && ! ($scheme === 'http' && ($host === 'localhost' || str_ends_with($host, '.localhost')))) {
            return null;
        }

        return $scheme.'://'.$host.(isset($p['port']) && $p['port'] !== ($scheme === 'https' ? 443 : 80) ? ':'.$p['port'] : '');
    }

    /**
     * The closest domain this site and a connected address both belong to, for the one small cookie both can read. Null: they
     * share nothing. Whether a shared ending is one that everybody shares ("co.uk") only browsers know; they refuse it then.
     */
    public function shared(): ?string
    {
        $own = self::labels(SiteAddress::root());
        foreach ($this->all() as $origin) {
            $common = [];
            foreach (self::labels($origin) as $i => $label) {
                if (($own[$i] ?? null) !== $label) {
                    break;
                }
                $common[] = $label;
            }
            if (count($common) > 1) {
                return implode('.', array_reverse($common));
            }
        }

        return null;
    }

    /** @return list<string> the parts of its host, last one first; none for a number */
    private static function labels(string $url): array
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return $host === '' || str_contains($host, ':') || filter_var($host, FILTER_VALIDATE_IP) ? [] : array_reverse(explode('.', $host));
    }
}
