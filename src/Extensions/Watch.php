<?php

namespace Forumwright\Extensions;

use Composer\Semver\Semver;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Newer versions of what's installed, and known security problems in it. Looked for once a day, when something is installed,
 * and when an admin opens the page. Pages only read what was found.
 */
final class Watch
{
    public function __construct(private readonly Catalog $catalog) {}

    /** @var array{newer: array<string, array<string, mixed>>, risks: array<string, list<array{title: string, link: ?string, in: string}>>, at: ?int, tried?: int}|null */
    private ?array $known = null;

    /** @return array{newer: array<string, array<string, mixed>>, risks: array<string, list<array{title: string, link: ?string, in: string}>>, at: ?int, tried?: int} */
    public function found(): array
    {
        // Every admin page asks this, for the number in the menu. In a file beside the extensions, so it never costs a query.
        if ($this->known === null) {
            $found = Sets::current() === null ? [] : Disk::read(self::file());
            /** @var array{newer: array<string, array<string, mixed>>, risks: array<string, list<array{title: string, link: ?string, in: string}>>, at: ?int, tried?: int} $known */
            $known = is_array($found['newer'] ?? null) && is_array($found['risks'] ?? null) && max($found['at'] ?? 0, $found['tried'] ?? 0) > now()->getTimestamp() - 3 * 86400 ? $found : ['newer' => [], 'risks' => [], 'at' => null];
            $this->known = $known;
        }

        return $this->known;
    }

    /** Asks Packagist itself, unless somebody did less than this many seconds ago. */
    public function look(int $older = 6 * 3600): void
    {
        if (($set = Sets::current()) === null) {
            self::forget();

            return;
        }
        $before = $this->found();
        if (max($before['at'] ?? 0, $before['tried'] ?? 0) > now()->getTimestamp() - $older) {
            return;
        }
        $installed = array_column(Sets::extensions($set), 'version', 'package');
        $newer = $this->catalog->newer($installed);
        if ($this->catalog->silent) {
            $newer += array_filter($before['newer'], fn (array $card, string $name) => isset($installed[$name]) && version_compare((string) $card['version'], $installed[$name], '>'), ARRAY_FILTER_USE_BOTH);
        }
        // Without an answer nobody has looked: the time stays, and a visit a second later doesn't wait for it again.
        $found = ['newer' => $newer, 'risks' => $this->risks($set, array_keys($installed)) ?? $before['risks'], 'at' => $this->catalog->silent ? $before['at'] : now()->getTimestamp(), 'tried' => now()->getTimestamp()];
        try {
            Disk::put(self::file(), $found);
        } catch (RuntimeException $e) {
            Disk::log($e); // a full disk: this visit still sees it
        }
        $this->known = $found;
    }

    /** Seconds until somebody may ask again, when that's at most this often. */
    public function wait(int $older): int
    {
        return max(0, max($this->found()['at'] ?? 0, $this->found()['tried'] ?? 0) + $older - now()->getTimestamp());
    }

    /** The last time somebody wanted to look, Packagist didn't answer. */
    public function unanswered(): bool
    {
        return ($this->found()['tried'] ?? 0) > ($this->found()['at'] ?? 0);
    }

    private static function file(): string
    {
        return Sets::root().'/found.json';
    }

    public static function forget(): void
    {
        @unlink(self::file());
        app(self::class)->known = null;
    }

    /**
     * @param  list<string>  $extensions
     * @return array<string, list<array{title: string, link: ?string, in: string}>>|null extension => what's known; null when nobody answered
     */
    private function risks(string $set, array $extensions): ?array
    {
        /** @var array<string, array<string, mixed>> $all */
        $all = array_column((array) (Disk::read(Sets::path($set).'/composer.lock')['packages'] ?? []), null, 'name');
        // Names from a private source are nobody else's business.
        $names = array_values(array_filter(array_keys($all), fn (string $n) => app(Sources::class)->of($n) === null));
        $out = [];
        try {
            foreach (array_chunk($names, 100) as $some) {
                $answer = Http::withUserAgent('Forumwright')->timeout(15)->connectTimeout(5)->asForm()->post(config('forumwright.catalog_url').'/api/security-advisories/', ['packages' => $some])->throw()->json('advisories');
                foreach ((array) $answer as $name => $list) {
                    foreach ((array) $list as $a) {
                        if (is_array($a) && isset($all[$name]) && Semver::satisfies((string) $all[$name]['version'], (string) ($a['affectedVersions'] ?? ''))) {
                            $link = is_string($a['link'] ?? null) && str_starts_with($a['link'], 'https://') ? $a['link'] : null;
                            foreach ($this->whoBrings((string) $name, $extensions, $all) as $extension) {
                                $out[$extension][] = ['title' => mb_substr((string) ($a['title'] ?? 'A security problem'), 0, 200), 'link' => $link, 'in' => (string) $name];
                            }
                        }
                    }
                }
            }
        } catch (Throwable) {
            return null;
        }

        return $out;
    }

    /**
     * @param  list<string>  $extensions
     * @param  array<string, array<string, mixed>>  $all
     * @return list<string>
     */
    private function whoBrings(string $name, array $extensions, array $all): array
    {
        return array_values(array_filter($extensions, function (string $extension) use ($name, $all): bool {
            $see = [$extension];
            $seen = [];
            while (($one = array_pop($see)) !== null) {
                if ($one === $name) {
                    return true;
                }
                if (! isset($seen[$one])) {
                    $seen[$one] = true;
                    $see = [...$see, ...array_keys((array) ($all[$one]['require'] ?? []))];
                }
            }

            return false;
        }));
    }
}
