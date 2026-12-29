<?php

namespace Forumwright\Embeds;

use Forumwright\Models\User;
use Forumwright\Support\SiteAddress;
use Illuminate\Contracts\Container\Container;
use Throwable;

/** Our own places in links: core's kinds, and those that extensions add. */
final class Places
{
    /** @var array<string, class-string<Place>> */
    private array $kinds = [
        'post' => Places\Posts::class, 'group' => Places\Groups::class, 'course' => Places\Courses::class,
        'article' => Places\Articles::class, 'member' => Places\Members::class, 'page' => Places\BuiltPages::class,
    ];

    /** @var array<string, true> kinds that failed on this page: left out from then on, so one fault is one line in the log */
    private array $out = [];

    public function __construct(private readonly Container $app) {}

    /** For one page: what failed on the last one gets another chance. */
    public function fresh(): self
    {
        $places = clone $this;
        $places->out = [];

        return $places;
    }

    public function leaveOut(string $kind, Throwable $why): void
    {
        $this->out[$kind] = true;
        report($why);
    }

    public function has(string $kind): bool
    {
        return isset($this->kinds[$kind]) && ! isset($this->out[$kind]);
    }

    /** @param class-string<Place> $class */
    public function add(string $class, string $owner): void
    {
        if (! is_subclass_of($class, Place::class)) {
            throw new \InvalidArgumentException("{$class} from {$owner} isn't a Forumwright\\Embeds\\Place, so its links stay links.");
        }
        // Before core's built pages, which look at any address that's one word.
        $this->kinds = [$owner.':'.$class => $class] + $this->kinds;
    }

    /**
     * The place a link leads to, or null when it leaves this site or isn't a place that opens up.
     *
     * @return array{0: string, 1: string}|null its kind and its key
     */
    public function find(string $url): ?array
    {
        if (str_starts_with($url, '/') ? str_starts_with($url, '//') : ! SiteAddress::isOwn($url)) {
            return null;
        }
        $base = trim((string) parse_url(SiteAddress::root(), PHP_URL_PATH), '/');
        $path = trim(rawurldecode((string) parse_url($url, PHP_URL_PATH)), '/');
        if ($base !== '' && ! str_starts_with($url, '/')) {
            if (! str_starts_with($path.'/', $base.'/')) {
                return null; // another site in a folder beside this one
            }
            $path = ltrim(substr($path, strlen($base)), '/');
        }
        $part = (string) parse_url($url, PHP_URL_FRAGMENT);
        foreach ($this->kinds as $kind => $class) {
            if (($key = $this->safely($kind, fn () => $this->kind($class)->key($path, $part))) !== null) {
                return [$kind, $key];
            }
        }

        return null;
    }

    /**
     * @param  non-empty-list<string>  $keys
     * @return array<int|string, array{0: string, 1: array<string, mixed>}>
     */
    public function open(string $kind, array $keys, ?User $reader): array
    {
        return $this->safely($kind, fn () => array_intersect_key($this->kind($this->kinds[$kind])->open($keys, $reader), array_flip($keys))) ?? [];
    }

    /** @param class-string<Place> $class */
    private function kind(string $class): Place
    {
        return $this->app->make($class);
    }

    /**
     * One kind that fails is a link that stays a link, not a broken page.
     *
     * @template T
     *
     * @param  callable(): T  $ask
     * @return T|null
     */
    private function safely(string $kind, callable $ask): mixed
    {
        try {
            return $this->has($kind) ? $ask() : null;
        } catch (Throwable $e) {
            $this->leaveOut($kind, $e);

            return null;
        }
    }
}
