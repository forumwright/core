<?php

namespace Forumwright\Admin;

use Closure;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Throwable;

use function Illuminate\Support\defer;

/**
 * The band at the top of an admin page: what's going on, one main button, and up to four rings. Every page has one,
 * and they're all the same height. HasHero is the short way to give a page its own; an extension's page without one gets a plain one
 * (Bands). A page that needs more in it draws it, first in its view:
 *
 *     <x-forumwright::admin.hero :hero="new Hero(area: 'content', icon: 'tag', title: '…', line: '…')">
 *         <button type="button" class="fh-do" wire:click="…">New tag</button>
 *     </x-forumwright::admin.hero>
 *
 * A ring says 't' (its words) under one of: 'v' (a number or a few letters), 'icon' (a Heroicon), 'dot' (a color) or
 * 'img' (a picture's address). 'c' is ok, wait or off; 'p' fills that share of the ring. A ring whose number couldn't
 * be had ('v' => null) is left out, so wrap anything that can fail or is slow in number() or count().
 *
 * @phpstan-type Ring array{t: string, v?: int|string|null, icon?: string, dot?: string|null, img?: string|null, serif?: bool, c?: string, p?: int, done?: bool, todo?: bool, now?: bool}
 */
final readonly class Hero
{
    /** Counted exactly up to here on every visit. */
    public const EXACT = 10_000;

    /**
     * @param  string  $area  site, people, content, reach or money; or how it's doing: good, needs, idle
     * @param  string|Htmlable  $icon  a Heroicon's name ("tag"), or a drawing of your own
     * @param  array{0: string, 1: string}|null  $chip  ok, wait or off, and its words
     * @param  list<Ring>  $rings
     * @param  bool  $steps  the rings are steps, one after the other
     * @param  string|null  $cover  a picture's address, shown faintly behind everything
     * @param  string|null  $tint  a color (#rrggbb) for the background instead of the area's
     */
    public function __construct(
        public string $area,
        public string|Htmlable $icon,
        public string|Htmlable $title,
        public string|Htmlable $line,
        public ?array $chip = null,
        public array $rings = [],
        public bool $steps = false,
        public ?string $cover = null,
        public ?string $tint = null,
    ) {}

    /** @return list<Ring> the ones there's something to say in */
    public function shown(): array
    {
        return array_values(array_filter($this->rings, fn (array $r) => isset($r['v']) || isset($r['icon']) || isset($r['dot']) || isset($r['img'])));
    }

    /**
     * Steps, with the ones before $at done.
     *
     * @param  list<string>  $steps
     * @return list<Ring>
     */
    public static function steps(array $steps, int $at): array
    {
        return array_map(fn (string $t, int $i) => $i + 1 < $at
            ? ['icon' => 'check', 'c' => 'ok', 't' => $t, 'done' => true]
            : ['v' => $i + 1, 't' => $t] + ($i + 1 === $at ? ['c' => 'wait', 'now' => true] : []), $steps, array_keys($steps));
    }

    /**
     * Anything for the hero that can fail: null when it does. The page opens without it, and the error is reported.
     *
     * @template T
     *
     * @param  Closure(): T  $find
     * @return T|null
     */
    public static function number(Closure $find): mixed
    {
        try {
            return $find();
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * How many rows, quick on any size: the database stops looking after 10,000. Past that it's the last full count,
     * which is made after the page has been sent and again every ten minutes. Null until there is one.
     *
     * @param  EloquentBuilder<*>|Builder  $query
     */
    public static function count(string $key, EloquentBuilder|Builder $query): ?int
    {
        return self::number(function () use ($key, $query): ?int {
            $q = $query instanceof EloquentBuilder ? $query->toBase() : $query;
            $n = DB::query()->fromSub((clone $q)->selectRaw('1 as found')->limit(self::EXACT + 1), 'some_rows')->count();
            if ($n <= self::EXACT) {
                return $n;
            }
            $key = 'forumwright:hero:'.$key;
            [$last, $at] = Cache::get($key, [null, 0]);
            if ($at < time() - 600) {
                defer(fn () => Cache::put($key, [$q->count(), time()], 86400 * 7), $key);
            }

            return $last;
        });
    }

    /** A number short enough for a ring: 950, 1.2k, 52k, 1.4M. Never rounded up. */
    public static function short(?int $n): ?string
    {
        return match (true) {
            $n === null => null,
            $n < 1000 => (string) $n,
            $n < 1_000_000 => self::tenths($n, 1000).'k',
            default => self::tenths($n, 1_000_000).'M',
        };
    }

    private static function tenths(int $n, int $unit): string
    {
        return $n >= $unit * 10 ? (string) intdiv($n, $unit) : (string) (intdiv($n * 10, $unit) / 10);
    }

    /** A Heroicon. A name that doesn't exist draws nothing, it doesn't break the page. */
    public static function icon(string $name, int $size): Htmlable
    {
        return self::number(fn () => new HtmlString(svg('heroicon-o-'.$name, '', ['width' => $size, 'height' => $size, 'aria-hidden' => 'true'])->toHtml())) ?? new HtmlString('');
    }
}
