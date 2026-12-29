<?php

namespace Forumwright\View;

use Closure;
use Forumwright\Models\User;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Support\HtmlString;
use LogicException;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * What extensions put beside members' names (Extend\View::besideNames). They're asked once for everybody on the page: core says
 * who's on it with expect(), before it draws the first name. Nothing is asked per name, so nothing can be a query per name.
 * Without such an extension there's no query and not a byte more.
 */
final class Names
{
    /** From this many people on, a question per person is a mistake that shows while developing. */
    private const MANY = 10;

    /** @var list<array{ask: Closure(list<int>): array<int, mixed>, priority: int, owner: string}> */
    private array $from = [];

    /** @var array<int, true> on this page, and not asked about yet */
    private array $expected = [];

    /** @var array<int, string> member => what stands beside their name, or '' */
    private array $known = [];

    private ?int $queries = null;

    public function __construct(private readonly Dispatcher $events, private readonly LoggerInterface $log, private readonly Application $app) {}

    /** @param Closure(list<int>): array<int, mixed> $ask */
    public function add(Closure $ask, int $priority, string $owner): void
    {
        if ($this->from === []) {
            // Who's on a page, and what the reader may see, is only true for one request.
            $this->events->listen(RequestHandled::class, function (): void {
                $this->expected = $this->known = [];
            });
            if ($this->app->environment('local', 'testing')) {
                $this->events->listen(QueryExecuted::class, function (): void {
                    $this->queries === null ?: $this->queries++;
                });
            }
        }
        $this->from[] = ['ask' => $ask, 'priority' => $priority, 'owner' => $owner];
        usort($this->from, static fn (array $a, array $b) => $b['priority'] <=> $a['priority']);
    }

    /** @param iterable<User|null> $people whose names the page is going to show */
    public function expect(iterable $people): void
    {
        if ($this->from === []) {
            return;
        }
        foreach ($people as $user) {
            if ($user !== null && ! isset($this->known[$user->id])) {
                $this->expected[(int) $user->id] = true;
            }
        }
    }

    /** Before a name: opens the line the two share, when there's something to put beside it. $text: the name is no element of its own. */
    public static function open(?User $user, ?string $via = null, bool $text = false): HtmlString
    {
        return new HtmlString(app(self::class)->of($user, $via) === '' ? '' : '<span class="fw-named">'.($text ? '<span>' : ''));
    }

    /** After the name, never inside its link. $via: they wrote from another network, so they're no member here. */
    public static function beside(?User $user, ?string $via = null, bool $text = false): HtmlString
    {
        $html = app(self::class)->of($user, $via);

        return new HtmlString($html === '' ? '' : ($text ? '</span>' : '').'<span class="fw-beside">'.$html.'</span></span>');
    }

    private function of(?User $user, ?string $via): string
    {
        if ($this->from === [] || $user === null || $via !== null) {
            return '';
        }
        if (! isset($this->known[$user->id])) {
            $this->expected[(int) $user->id] = true;
            $this->ask();
        }

        return $this->known[$user->id];
    }

    private function ask(): void
    {
        $ids = array_keys($this->expected);
        $this->known += array_fill_keys($ids, '');
        $this->expected = [];
        // Not for deleted accounts, the AI helper and people from other networks: they aren't members here.
        $ids = array_map(intval(...), User::query()->whereKey($ids)->whereNull('anonymized_at')->fromHere()->people()->pluck('id')->all());
        if ($ids === []) {
            return;
        }
        foreach ($this->from as $from) {
            $this->queries = 0;
            try {
                foreach (($from['ask'])($ids) as $id => $what) {
                    if (in_array($id, $ids, true)) {
                        $this->known[$id] .= $what instanceof Htmlable ? $what->toHtml() : e((string) $what);
                    }
                }
            } catch (Throwable $e) {
                $this->log->error("What {$from['owner']} puts beside names failed: ".$e->getMessage(), ['exception' => $e]);
                $this->known[$ids[0]] .= Broken::note('beside names', $from['owner'], $e); // once, not beside everybody
            }
            $asked = $this->queries;
            $this->queries = null;
            if (count($ids) >= self::MANY && $asked >= count($ids)) {
                throw new LogicException("{$from['owner']} made {$asked} database queries for ".count($ids).' names: one for all of them is enough (whereIn). This stops only while developing.');
            }
        }
    }
}
