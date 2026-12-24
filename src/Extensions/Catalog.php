<?php

namespace Forumwright\Extensions;

use Composer\MetadataMinifier\MetadataMinifier;
use Composer\Semver\Semver;
use Composer\Semver\VersionParser;
use Forumwright\Forumwright;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * What there is to install, from Packagist. Only asked when someone in the admin looks, after the page has opened, and
 * remembered for a while. Nothing about this site is sent along.
 *
 * @phpstan-type Card array{package: string, name: string, by: string, about: string, icon: string, color: string, kind: string, downloads: ?int, version: string, released: ?string, needs: string, php: string, brings: list<string>, license: string, source: ?string, support: ?string, fits: bool, why: ?string, adds: list<string>, data: list<string>, news: ?string}
 */
final class Catalog
{
    public const KINDS = ['community' => 'Community', 'content' => 'Content', 'theme' => 'Themes', 'language' => 'Languages'];

    /** Something new may be there any moment: nothing found is only remembered so that typing doesn't ask twice. Packagist keeps it five minutes itself. */
    private const NOTHING = 60;

    /** Packagist left one of the last questions without an answer. */
    public bool $silent = false;

    /** Why a source's package couldn't be looked up, when there's something to say about it. */
    public ?string $refused = null;

    public function __construct(private readonly Sources $sources) {}

    /**
     * @return array{cards: list<Card>, more: bool, none: bool}|null null when Packagist didn't answer; none: there isn't one at all yet
     */
    public function search(string $words, int $page = 1): ?array
    {
        $words = mb_substr(trim($words), 0, 100);
        $page = max(1, min(50, $page));
        if ($page === 1 && ($card = $this->one($words)) !== null) {
            return ['cards' => [$card], 'more' => false, 'none' => false]; // a whole package name
        }
        $found = $this->remember('search:'.md5($words).':'.$page, function () use ($words, $page): array {
            $answer = $this->http()->get(config('forumwright.catalog_url').'/search.json', ['q' => $words, 'type' => 'forumwright-extension', 'per_page' => 15, 'page' => $page])->throw()->json();
            $list = [];
            foreach ((array) ($answer['results'] ?? []) as $r) {
                if (is_array($r) && self::isName($r['name'] ?? null)) {
                    $list[$r['name']] = (int) ($r['downloads'] ?? 0);
                }
            }

            return ['list' => $list, 'more' => isset($answer['next'])];
        });
        if ($found === null) {
            return null;
        }
        $cards = [];
        foreach ($this->packages(array_keys($found['list'])) as $name => $versions) {
            if (($card = $this->card($name, $versions, $found['list'][$name])) !== null) {
                $cards[] = $card;
            }
        }

        return ['cards' => $cards, 'more' => $found['more'], 'none' => $words === '' && $page === 1 && $found['list'] === []];
    }

    /** @return Card|null */
    public function one(string $package): ?array
    {
        return self::isName($package) ? $this->card($package, $this->packages([$package])[$package] ?? [], null) : null;
    }

    /**
     * The newer version each of these can go to here. It always asks, and falls back on what's remembered: Watch knows when it's time.
     *
     * @param  array<string, string>  $installed  package => version
     * @return array<string, Card>
     */
    public function newer(array $installed): array
    {
        $out = [];
        foreach ($this->packages(array_keys($installed), fresh: true) as $name => $versions) {
            $card = $this->card($name, $versions, null);
            if ($card !== null && $card['fits'] && version_compare($card['version'], $installed[$name], '>')) {
                $out[$name] = $card;
            }
        }

        return $out;
    }

    public static function isName(mixed $name): bool
    {
        return is_string($name) && preg_match('~^[a-z0-9]([_.-]?[a-z0-9]+)*/[a-z0-9](([_.]|-{1,2})?[a-z0-9]+)*$~D', $name) === 1;
    }

    /**
     * Every version of these, newest first. One that doesn't answer is left out.
     *
     * @param  list<string>  $names
     * @return array<string, list<array<string, mixed>>>
     */
    private function packages(array $names, bool $fresh = false): array
    {
        $this->silent = false;
        $out = $ask = [];
        foreach ($names as $name) {
            $has = Cache::get('forumwright:catalog:'.$name);
            if (is_array($has)) {
                $out[$name] = $has;
            }
            if ($fresh || ! is_array($has)) {
                $ask[] = $name;
            }
        }
        foreach ($ask as $i => $name) {
            if (($source = $this->sources->of($name)) !== null) {
                unset($ask[$i]); // never asked about on Packagist
                if (($versions = $this->fromSource($source, $name)) !== null) {
                    Cache::put('forumwright:catalog:'.$name, $out[$name] = $this->kept($versions), $versions === [] ? self::NOTHING : 3600);
                }
            }
        }
        $ask = array_values($ask);
        if ($ask !== []) {
            /** @var array<string, Response|Throwable> $answers */
            $answers = Http::pool(fn (Pool $pool) => array_map(fn (string $n) => $pool->as($n)->withUserAgent('Forumwright')->timeout(10)->connectTimeout(5)->get(config('forumwright.catalog_packages_url').'/p2/'.$n.'.json'), $ask));
            foreach ($answers as $name => $answer) {
                if (! $answer instanceof Response || ! ($answer->ok() || $answer->notFound())) {
                    $this->silent = true;

                    continue;
                }
                $versions = array_filter((array) ($answer->json()['packages'][$name] ?? []), 'is_array');
                /** @var list<array<string, mixed>> $versions */
                $versions = $answer->json('minified') === 'composer/2.0' ? MetadataMinifier::expand(array_values($versions)) : array_values($versions);
                $out[$name] = $this->kept($versions);
                Cache::put('forumwright:catalog:'.$name, $out[$name], $versions === [] ? self::NOTHING : 3600);
            }
        }

        return array_replace(array_intersect_key(array_flip($names), $out), $out); // in the order asked for
    }

    /**
     * Only what the screens show: a long history is a lot to keep.
     *
     * @param  list<array<string, mixed>>  $versions
     * @return list<array<string, mixed>>
     */
    private function kept(array $versions): array
    {
        return array_map(fn (array $v) => array_intersect_key($v, array_flip(['version', 'version_normalized', 'description', 'type', 'time', 'license', 'authors', 'require', 'extra', 'source', 'support'])), array_slice($versions, 0, 40));
    }

    /**
     * @param  array{id: string, url: string, vendors: list<string>, user: string, key: string}  $source
     * @return list<array<string, mixed>>|null
     */
    private function fromSource(array $source, string $name): ?array
    {
        try {
            $list = (array) $this->sources->request($source['url'])->get($source['url'].'/packages.json')->throw()->json();
            $versions = $list['packages'][$name] ?? null;
            if ($versions === null && is_string($list['metadata-url'] ?? null)) {
                $at = str_replace('%package%', $name, $list['metadata-url']);
                $at = str_starts_with($at, '/') ? (string) preg_replace('~^(https?://[^/]+).*$~', '$1', $source['url']).$at : $at;
                $answer = (array) $this->sources->request($at)->get($at)->throw()->json();
                $versions = $answer['packages'][$name] ?? [];
                $versions = ($answer['minified'] ?? '') === 'composer/2.0' ? MetadataMinifier::expand(array_values((array) $versions)) : $versions;
            }
        } catch (Refused $e) {
            $this->refused = $e->getMessage();

            return null;
        } catch (Throwable) {
            return null;
        }
        $versions = array_values(array_filter((array) $versions, fn ($v) => is_array($v) && isset($v['version'])));
        usort($versions, fn (array $a, array $b) => version_compare(ltrim((string) $b['version'], 'v'), ltrim((string) $a['version'], 'v')));

        return $versions;
    }

    /**
     * @param  list<array<string, mixed>>  $versions
     * @return Card|null
     */
    private function card(string $name, array $versions, ?int $downloads): ?array
    {
        $versions = array_values(array_filter($versions, fn (array $v) => ($v['type'] ?? '') === 'forumwright-extension' && isset($v['require']['forumwright/core']) && VersionParser::parseStability((string) $v['version']) === 'stable'));
        if ($versions === []) {
            return null;
        }
        // The newest that works here; when none does, the newest, with the reason.
        $v = null;
        foreach ($versions as $one) {
            if ($this->misfit($one) === null) {
                $v = $one;
                break;
            }
        }
        $why = $v === null ? $this->misfit($versions[0]) : null;
        $v ??= $versions[0];
        $own = is_array($v['extra']['forumwright'] ?? null) ? $v['extra']['forumwright'] : [];
        [$vendor, $short] = explode('/', $name);
        $web = fn (mixed $url): ?string => is_string($url) && preg_match('~^https?://~i', $url) ? $url : null;

        return [
            'package' => $name, 'name' => Str::limit((string) ($own['name'] ?? Str::headline($short)), 60), 'by' => (string) (is_string($v['authors'][0]['name'] ?? null) ? $v['authors'][0]['name'] : $vendor),
            'about' => Str::limit((string) ($v['description'] ?? ''), 300), ...Extension::face($own), 'kind' => isset(self::KINDS[$own['kind'] ?? '']) ? (string) $own['kind'] : '',
            'downloads' => $downloads, 'version' => ltrim((string) $v['version'], 'v'), 'released' => is_string($v['time'] ?? null) ? $v['time'] : null, 'needs' => (string) $v['require']['forumwright/core'],
            'php' => (string) ($v['require']['php'] ?? ''), 'brings' => array_values(array_filter(array_keys((array) $v['require']), fn ($n) => str_contains((string) $n, '/') && $n !== 'forumwright/core')),
            'license' => implode(', ', array_filter((array) ($v['license'] ?? []), 'is_string')), 'source' => $web($v['source']['url'] ?? null), 'support' => $web($v['support']['forum'] ?? $v['support']['issues'] ?? null),
            'fits' => $why === null, 'why' => $why, 'adds' => self::said($own['adds'] ?? null, 8, 120), 'data' => self::said($own['data'] ?? null, 6, 240), 'news' => self::news($web($v['source']['url'] ?? null)),
        ];
    }

    /**
     * The developer's own words, shown as plain text.
     *
     * @return list<string>
     */
    private static function said(mixed $lines, int $most, int $long): array
    {
        return array_slice(array_map(fn (string $l) => Str::limit(Str::squish($l), $long), array_values(array_filter(is_string($lines) ? [$lines] : (array) $lines, fn ($l) => is_string($l) && trim($l) !== ''))), 0, $most);
    }

    /** Where a version's notes are, on the places that have a page for them. */
    private static function news(?string $source): ?string
    {
        return $source !== null && preg_match('~^https://(github\.com|codeberg\.org|gitlab\.com)/([\w.-]+/[\w.-]+?)(\.git)?/?$~', $source, $m) ? "https://{$m[1]}/{$m[2]}".($m[1] === 'gitlab.com' ? '/-' : '').'/releases' : null;
    }

    /**
     * The newest version of this that a Forumwright can run, from what's remembered: it asks nobody.
     */
    public function versionFor(string $package, string $forumwright): ?string
    {
        foreach ((array) Cache::get('forumwright:catalog:'.$package, []) as $v) {
            if (is_array($v) && VersionParser::parseStability((string) $v['version']) === 'stable' && ExtensionManager::fits((string) ($v['require']['forumwright/core'] ?? ''), $forumwright)) {
                return ltrim((string) $v['version'], 'v');
            }
        }

        return null;
    }

    /** @param array<string, mixed> $version */
    private function misfit(array $version): ?string
    {
        foreach (['forumwright/core' => ['Forumwright', Forumwright::version()], 'php' => ['PHP', PHP_VERSION]] as $what => [$say, $have]) {
            $needs = $version['require'][$what] ?? null;
            try {
                if (is_string($needs) && ! Semver::satisfies($have, $needs)) {
                    return "Needs {$say} ".(preg_match('/^[\^~>=v ]*(\d[\d.]*)$/', $needs, $m) ? $m[1] : $needs);
                }
            } catch (\UnexpectedValueException) {
                return "It doesn’t say clearly which {$say} it needs";
            }
        }

        return null;
    }

    private function http(): PendingRequest
    {
        return Http::withUserAgent('Forumwright')->acceptJson()->timeout(10)->connectTimeout(5);
    }

    /**
     * @template T of array{list: array<mixed>, ...}
     *
     * @param  \Closure(): T  $ask
     * @return T|null
     */
    private function remember(string $key, \Closure $ask): ?array
    {
        $key = 'forumwright:catalog:'.$key;
        if (is_array($has = Cache::get($key))) {
            /** @var T */
            return $has;
        }
        try {
            $got = $ask();
        } catch (Throwable) {
            return null;
        }
        Cache::put($key, $got, $got['list'] === [] ? self::NOTHING : 3600);

        return $got;
    }
}
