<?php

namespace Forumwright\Pages;

use Forumwright\Door\Door;
use Forumwright\Door\Openings;
use Forumwright\Models\Page;
use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Illuminate\Contracts\View\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;

/**
 * Turns a page's blocks into HTML. What never changes by itself is drawn once, when the page is published, and kept
 * with it. What fills itself in is drawn for everyone who may see the same things and kept in the cache for about a
 * minute; when it's older, one visitor draws it again and the others get the last one meanwhile.
 *
 * @phpstan-type Part array{id: string, type: string, v: int, who: ?string, html?: string, retry?: int, block?: array<string, mixed>, at?: array{main: bool, first: bool, under: string}}
 */
final class Renderer
{
    /** Goes up when the section around every block changes. */
    private const VERSION = 1;

    /** Any of these in a drawing: the page needs the second stylesheet, too. */
    private const STYLES = '/class="[^"]*\b(?:pb-lit|pb-sign|pb-frame|pb-serp|pb-seg|pb-pill|pb-enter-lines|is-screens|is-tint|pb-list|pb-sum|pb-notes|pb-per|pb-under)\b/';

    /** What the owner should know: {page id: {block id: its kind, or "page"}} for what can't be drawn. */
    public const TROUBLE = 'pages.trouble';

    /** Seconds until something that couldn't be drawn is tried again. */
    private const RETRY = 600;

    /** How long a visitor waits for another one who's drawing the same: longer than any drawing takes. */
    private const WAIT_MS = 3000;

    /** @var list<array<string, mixed>> what the blocks that fill themselves say to search engines, on the page drawn last */
    private array $said = [];

    /** @var list<string>|null the paths of the places behind the door of a closed community */
    private ?array $inside = null;

    public function __construct(private readonly BlockRegistry $registry, private readonly Pictures $pictures, private readonly Factory $views, private readonly Settings $settings, private readonly Epoch $epoch) {}

    /**
     * A published page, for this visitor.
     *
     * @param  Audience|null  $as  draw it for someone else (the editor's "signed out")
     */
    public function page(Page $page, ?User $viewer, ?Audience $as = null): string
    {
        $who = $as ?? new Audience($viewer);
        $drawn = $page->drawn ?? ['parts' => []];
        // One visitor draws it again; the others, and everyone when that fails, get the last good drawing.
        if ($this->stale($drawn['parts']) && Cache::add('fw:page:redraw:'.$page->id.'.'.$page->version, 1, self::RETRY)) {
            $drawn = $this->redraw($page, $drawn);
        }
        $parts = $drawn['parts'];
        $parts = array_values(array_filter($parts, fn (array $p): bool => $who->is($p['who'] ?? null)));
        $filled = $this->fill($page, $parts, $who);

        return self::leading(implode('', array_map(fn (array $p): string => $this->within($p['html'] ?? $filled[$p['id']] ?? '', $p['type'], $who), $parts)));
    }

    /**
     * What the page drawn last tells search engines: what was written down when it was published, and what the blocks that fill themselves show now.
     *
     * @return list<array<string, mixed>>
     */
    public function facts(Page $page): array
    {
        return [...($page->drawn['facts'] ?? []), ...$this->said];
    }

    /**
     * What a page loads, all of it in the head: nothing may jump when it arrives.
     *
     * @return list<string>
     */
    public static function files(string $html): array
    {
        return ['resources/css/pages.css', ...(preg_match(self::STYLES, $html) === 1 ? ['resources/css/pages-more.css'] : []), ...(str_contains($html, 'data-pb-js') || str_contains($html, ' pb-enter-lines') ? ['resources/js/page-parts.js'] : []), ...(str_contains($html, 'data-pb-writing') ? ['resources/js/page-writing.js'] : [])];
    }

    /** Without the buttons to a part this reader doesn't get: it's hidden, for others only, or has nothing to show. */
    private static function leading(string $html): string
    {
        return ! str_contains($html, ' href="#') ? $html : self::rows(preg_replace_callback('~<a class="pb-b [^"]*" href="#([^"]+)">.*?</a>~s', fn (array $m): string => $m[1] === 'main' || str_contains($html, ' id="'.$m[1].'"') ? $m[0] : '', $html) ?? $html);
    }

    /** A row of links that lost all of them goes as a whole, or its color and its room would stay behind. */
    private static function rows(string $html): string
    {
        return ! str_contains($html, '></nav>') ? $html : preg_replace('~<section [^>]*>(?:(?!</section>|<nav).)*<nav class="pb-w pb-chips"[^>]*></nav>.*?</section>~s', '', $html) ?? $html;
    }

    /**
     * What's kept with a published page: its parts, its look, and what it tells search engines.
     *
     * @param  array{blocks: list<array<string, mixed>>, look: array<string, mixed>|null}  $live
     * @param  list<Part>  $before
     * @return array{parts: list<Part>, look: array<string, mixed>|null, facts: list<array<string, mixed>>, picture: mixed, css?: string, fonts?: list<string>}
     */
    public function draw(array $live, array $before = []): array
    {
        $facts = [];
        foreach ($live['blocks'] as $b) {
            $type = empty($b['hidden']) && empty($b['who']) ? $this->registry->get($b['type']) : null;
            $facts[] = $type === null || $this->fills($type, $b) ? null : $this->told($type, $b['c']); // the others' go with each drawing
        }

        // Only with fine tuning: its blocks' rules and fonts.
        $tuned = array_filter(['css' => Design::css($live['blocks'], $live['look']), 'fonts' => Tune::fonts($live['look'], $live['blocks'])]);

        return ['parts' => $this->compile($live['blocks'], $before), 'look' => $live['look'], 'facts' => array_values(array_filter($facts)), 'picture' => Pictures::firstIn($live['blocks'])] + $tuned;
    }

    /**
     * A draft, for someone looking at it before it's published.
     *
     * @param  array{blocks: list<array<string, mixed>>, look: array<string, mixed>|null}  $live
     */
    public function preview(array $live, Audience $who): string
    {
        $html = '';
        $blocks = array_values(array_filter($live['blocks'], fn (array $b): bool => empty($b['hidden']) && $who->is($b['who'] ?? null)));
        $this->pictures->prime($blocks);
        foreach ($blocks as $i => $b) {
            $html .= $this->within($this->block($b, $who, $this->place($blocks, $i)), $b['type'], $who);
        }

        return self::leading($html);
    }

    /**
     * A block for these people. Strangers don't get its buttons to the discussions, the groups and so on while the community
     * is closed: "Look around first" would only lead to the door. Members share the drawing, so they go here and not in Draw.
     */
    private function within(string $html, string $type, Audience $who): string
    {
        if (! $who->outside() || ! str_contains($html, 'class="pb-b ') || $this->registry->get($type)?->keepsButtons() === true) {
            return $html;
        }
        $inside = $this->inside ??= array_values(array_map(fn (string $name): string => (string) parse_url(route($name), PHP_URL_PATH), array_filter(Link::PLACES, function (string $name): bool {
            $route = Route::getRoutes()->getByName($name);

            return $route !== null && ! app(Openings::class)->has($route, app(Door::class)->waiting());
        })));
        $html = (string) preg_replace_callback('~<a class="pb-b [^"]*" href="([^"]*)".*?</a>~s', function (array $a) use ($inside): string {
            $href = html_entity_decode($a[1], ENT_QUOTES | ENT_HTML5);

            return ! Link::outside($href) && in_array(parse_url($href, PHP_URL_PATH), $inside, true) ? '' : $a[0];
        }, $html);

        return self::rows(str_replace('<div class="pb-buttons"></div>', '', $html));
    }

    /**
     * Draws what never changes, and leaves a gap for what does.
     *
     * @param  list<array<string, mixed>>  $blocks
     * @param  list<Part>  $before  the last drawing: a block whose kind is gone (its extension is off) keeps what it had
     * @return list<Part>
     */
    public function compile(array $blocks, array $before = []): array
    {
        $had = array_column($before, null, 'id');
        $blocks = array_values(array_filter($blocks, fn (array $b): bool => empty($b['hidden'])));
        $this->pictures->prime($blocks);
        $parts = [];
        $needsMain = true;
        foreach ($blocks as $i => $b) {
            $type = $this->registry->get($b['type']);
            $main = $needsMain && $type?->opens() === true;
            if ($main && empty($b['who'])) {
                $needsMain = false; // the next opening is an ordinary heading, unless this one is for some people only
            }
            $at = ['main' => $main, 'first' => $i === 0, 'under' => self::ground($blocks[$i + 1] ?? null)];
            $part = ['id' => $b['id'], 'type' => $b['type'], 'v' => $this->version($type), 'who' => $b['who'] ?? null];
            if ($type === null) {
                $part['html'] = $had[$b['id']]['html'] ?? '';
            } elseif ($this->perVisitor($type, $clean = ['c' => $this->cleaned($type, $b)] + $b) || $this->keeps($type, $b) !== null) {
                $part += ['block' => $clean, 'at' => $at]; // cleaned, so nobody has to ask for its fields again at a visit
            } else {
                $html = $this->attempt($b, null, $at);
                $part += $html !== null ? ['html' => $html] : ['html' => $had[$b['id']]['html'] ?? '', 'retry' => now()->getTimestamp() + self::RETRY];
            }
            $parts[] = $part;
        }

        return $parts;
    }

    /**
     * One block as HTML, its section around it.
     *
     * @param  array<string, mixed>  $b
     * @param  array{main: bool, first: bool, under: string}  $at
     */
    public function block(array $b, ?Audience $who, array $at, bool $editing = false): string
    {
        if ($this->registry->get($b['type']) === null) {
            return $editing ? $this->section($b, $at, '<div class="pb-w"><p class="pb-gone">'.e(__('forumwright::pages.block_gone')).'</p></div>') : '';
        }

        return $this->attempt($b, $who, $at, $editing) ?? ($editing ? $this->section($b, $at, '<div class="pb-w"><p class="pb-gone">'.e(__('forumwright::pages.block_broken')).'</p></div>') : '');
    }

    /**
     * The same, or null when it can't be drawn: one broken block, not a broken page.
     *
     * @param  array<string, mixed>  $b
     * @param  array{main: bool, first: bool, under: string}  $at
     */
    private function attempt(array $b, ?Audience $who, array $at, bool $editing = false, bool $cleaned = false): ?string
    {
        $type = $this->registry->get($b['type']);
        if ($type === null) {
            return null;
        }
        try {
            // A block added since its last change may have fields this one doesn't know: each gets its empty value.
            $c = $cleaned ? $b['c'] : Field::cleanAll($type->fields(), $b['c']);
            if ($who !== null && ! $type->isFor($who, $c)) {
                return '';
            }
            $layout = isset($type->layouts()[$b['layout'] ?? '']) ? $b['layout'] : (string) array_key_first($type->layouts());
            $who ??= new Audience;
            $data = $type->data($c, $this->perVisitor($type, ['c' => $c] + $b) ? $who->alone() : $who);
            $inner = $this->views->make($type->view(), $data + ['c' => $c, 'layout' => $layout, 'd' => new Draw($b['id'], $this->pictures, $editing, $at['main'], $at['first'], '', $b['above'] ?? '')])->render();
        } catch (\Throwable $e) {
            report($e);

            return null;
        }

        return trim($inner) === '' ? '' : $this->section(['layout' => $layout] + $b, $at, $inner);
    }

    /**
     * A block's place on the page: whether its heading is the main one, and what's below it.
     *
     * @param  list<array<string, mixed>>  $blocks
     * @return array{main: bool, first: bool, under: string}
     */
    public function place(array $blocks, int $i): array
    {
        $main = $this->registry->get($blocks[$i]['type'] ?? '')?->opens() === true;
        for ($j = 0; $j < $i && $main; $j++) {
            $main = ! empty($blocks[$j]['who']) || ! empty($blocks[$j]['hidden']) || $this->registry->get($blocks[$j]['type'])?->opens() !== true;
        }

        return ['main' => $main, 'first' => $i === 0, 'under' => self::ground($blocks[$i + 1] ?? null)];
    }

    /** Whatever was drawn before may show something people can't see now: a new key for every drawing. */
    public function forget(): void
    {
        $this->epoch->changed();
    }

    /**
     * @param  array<string, mixed>  $b
     * @param  array{main: bool, first: bool, under: string}  $at
     */
    private function section(array $b, array $at, string $inner): string
    {
        $design = $b['design'] ?? [];
        $class = 'pb-s pb-'.$b['type'].($b['layout'] ? ' is-'.$b['layout'] : '').' on-'.($b['tone'] ?? 'page').Design::classes($design);

        return '<section id="b-'.e($b['id']).'" class="'.e($class).'">'.implode('', array_map(fn (string $name): string => '<i class="pb-part" id="'.e($name).'"></i>', Pages::parts($b))).Design::back($design, $this->pictures, $at['first']).self::portable($inner).Design::edge($design, $at['under']).'</section>';
    }

    /**
     * @param  list<Part>  $parts
     * @return array<string, string> by block id
     */
    private function fill(Page $page, array $parts, Audience $who): array
    {
        $this->said = [];
        $live = $own = [];
        foreach ($parts as $p) {
            $type = isset($p['block']) ? $this->registry->get($p['type']) : null;
            if ($type !== null && $this->perVisitor($type, $p['block'])) { // for this visitor alone: drawn now, and never kept
                $own[$p['id']] = $this->attempt($p['block'], $who, $p['at'], cleaned: true);
                $this->trouble($page->id, $p['id'], $own[$p['id']] === null ? $p['type'] : null);
            } elseif ($type !== null) {
                $live[] = ['v' => $this->version($type)] + $p;
            }
        }
        $own = array_map(strval(...), $own);
        if ($live === []) {
            return $own;
        }
        $base = 'fw:page:'.$this->epoch->now().':'.$page->id.'.'.$page->version.':'.app()->getLocale().':'.$who->key().':';
        $keys = [];
        foreach ($live as $p) {
            $keys[$p['id']] = $base.$p['id'].$this->varies($this->registry->get($p['type']), $p['block'], $who); // not its version: the last drawing stays good when a newer one can't be made
        }
        $kept = Cache::many(array_values($keys));
        // By reference, both: they're asked again after waiting.
        $there = function (array $p) use (&$kept, $keys): bool {
            return isset($kept[$keys[$p['id']]]);
        };
        $now = now()->getTimestamp();
        $fresh = function (array $p) use (&$kept, $keys, $now): bool {
            return ($kept[$keys[$p['id']]]['until'] ?? 0) > $now && $kept[$keys[$p['id']]]['v'] === $p['v'];
        };
        if (array_filter($live, $fresh) !== $live) {
            $mine = Cache::add($base.'busy', 1, 20);
            $missing = array_filter($live, $there) !== $live;
            // Everything is there and only a little old: one visitor draws it again, the others don't wait. Something
            // is missing: they wait for the one who's drawing it, so fifty at once don't all draw the same.
            for ($i = 0; $missing && ($i === 0 || (! $mine && $i < self::WAIT_MS / 50)); $i++) {
                $i > 0 && usleep(50_000);
                $kept = Cache::many(array_values($keys));
                $missing = array_filter($live, $there) !== $live;
            }
            $old = $mine || $missing ? array_filter($live, fn (array $p): bool => ! $fresh($p)) : [];
            $this->pictures->prime(array_column($old, 'block'));
            foreach ($old as $p) {
                $key = $keys[$p['id']];
                $for = max(10, (int) $this->keeps($this->registry->get($p['type']), $p['block']));
                $html = $this->attempt($p['block'], $who, $p['at']);
                $this->trouble($page->id, $p['id'], $html === null ? $p['type'] : null);
                $facts = $html !== null && $html !== '' && empty($p['who']) ? $this->told($this->registry->get($p['type']), $p['block']['c']) : null; // what isn't shown isn't told either
                $kept[$key] = $html !== null ? ['html' => $html, 'until' => $now + $for, 'v' => $p['v'], 'facts' => $facts] : ['html' => $kept[$key]['html'] ?? '', 'until' => $now + 60, 'v' => $p['v'], 'facts' => $kept[$key]['facts'] ?? null];
                Cache::put($key, $kept[$key], $html !== null ? $for * 3 : 3600);
            }
            $mine && Cache::forget($base.'busy');
        }

        $this->said = array_values(array_filter(array_map(fn (string $key): ?array => $kept[$key]['facts'] ?? null, $keys)));

        return $own + array_map(fn (string $key): string => (string) ($kept[$key]['html'] ?? ''), $keys);
    }

    /**
     * What a block tells search engines, or null: they do without rather than the page.
     *
     * @param  array<string, mixed>  $content
     * @return array<string, mixed>|null
     */
    private function told(?Block $type, array $content): ?array
    {
        try {
            return $type?->facts(Field::cleanAll($type->fields(), $content));
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * Whether it shows what's happening now, the same for everybody who sees the same.
     *
     * @param  array<string, mixed>  $b
     */
    private function fills(Block $type, array $b): bool
    {
        return $this->keeps($type, $b) !== null && ! $this->perVisitor($type, ['c' => $this->cleaned($type, $b)] + $b);
    }

    /**
     * After an update changed how a block is drawn. Whatever goes wrong here, the page people saw before stays.
     *
     * @param  array<string, mixed>  $drawn
     * @return array<string, mixed>
     */
    private function redraw(Page $page, array $drawn): array
    {
        try {
            $live = Page::query()->whereKey($page->id)->firstOrFail(['id', 'live'])->live;
            $new = $this->draw($live ?? ['blocks' => [], 'look' => null], $drawn['parts']);
            Page::query()->whereKey($page->id)->where('version', $page->version)->toBase()->update(['drawn' => json_encode($new, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
            $this->drew($page->id, $new['parts']);
            Cache::forget('fw:page:redraw:'.$page->id.'.'.$page->version);

            return $new;
        } catch (\Throwable $e) {
            report($e);
            $this->trouble($page->id, 'page', 'page');

            return $drawn;
        }
    }

    /**
     * Notes which blocks of a page couldn't be drawn, for the owner, and forgets the ones that can again.
     *
     * @param  list<Part>  $parts
     */
    public function drew(int $page, array $parts): void
    {
        $all = (array) $this->settings->get(self::TROUBLE, []);
        $live = array_column(array_filter($parts, fn (array $p): bool => isset($p['block'])), 'type', 'id');
        $now = array_intersect_key($all[$page] ?? [], $live) + array_column(array_filter($parts, fn (array $p): bool => isset($p['retry'])), 'type', 'id');
        $this->note($all, [$page => $now] + $all);
    }

    private function trouble(int $page, string $what, ?string $type): void
    {
        $all = (array) $this->settings->get(self::TROUBLE, []);
        $now = $all;
        if ($type !== null) {
            $now[$page][$what] = $type;
        } else {
            unset($now[$page][$what]);
        }
        $this->note($all, $now);
    }

    /**
     * @param  array<int, array<string, string>>  $was
     * @param  array<int, array<string, string>>  $now
     */
    private function note(array $was, array $now): void
    {
        $now = array_filter($now);
        if ($now != $was) { // nearly always the same, and then it costs nothing
            $now === [] ? $this->settings->forget(self::TROUBLE) : $this->settings->set(self::TROUBLE, $now);
        }
    }

    /** @param array<string, mixed> $b */
    private function keeps(?Block $type, array $b): ?int
    {
        try {
            return $type?->keeps(Field::cleanAll($type->fields(), $b['c']));
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * Done once, when the page is published or drawn again: a list to pick from can be a question to the database, and nobody wants that at each visit.
     *
     * @param  array<string, mixed>  $b
     * @return array<string, mixed>
     */
    private function cleaned(Block $type, array $b): array
    {
        try {
            return Field::cleanAll($type->fields(), $b['c']);
        } catch (\Throwable $e) {
            report($e);

            return $b['c'];
        }
    }

    /**
     * One that can't say it is never kept. It's asked with its content cleaned: a part nobody has filled in yet has none at all.
     *
     * @param  array<string, mixed>  $b
     */
    private function perVisitor(Block $type, array $b): bool
    {
        try {
            return $type->perVisitor($b['c']);
        } catch (\Throwable $e) {
            report($e);

            return true;
        }
    }

    /**
     * What a block's drawing depends on besides who sees the same posts and groups. One that can't say gets a drawing nobody else is given.
     *
     * @param  array<string, mixed>  $b
     */
    private function varies(?Block $type, array $b, Audience $who): string
    {
        try {
            return (string) $type?->varies(Field::cleanAll($type->fields(), $b['c']), $who);
        } catch (\Throwable $e) {
            report($e);

            return ':'.bin2hex(random_bytes(8));
        }
    }

    /** @param list<Part> $parts */
    private function stale(array $parts): bool
    {
        foreach ($parts as $p) {
            $type = $this->registry->get($p['type']);
            if ($type !== null && ($p['v'] !== $this->version($type) || ($p['retry'] ?? PHP_INT_MAX) <= now()->getTimestamp())) {
                return true;
            }
        }

        return false;
    }

    /** 0 while its kind is missing: when the extension comes back, that's a change. */
    private function version(?Block $type): int
    {
        return $type === null ? 0 : self::VERSION * 1000 + $type->version();
    }

    /** @param array<string, mixed>|null $b the block below, for the shape of this one's edge */
    private static function ground(?array $b): string
    {
        $own = $b['design'] ?? [];

        return ($own['bg'] ?? '') === 'color' && isset($own['one']) ? $own['one'] : match ($b['tone'] ?? 'page') {
            'soft' => 'var(--fw-accent-soft)', 'accent' => 'var(--fw-accent)', 'dark' => 'var(--pb-dark)', default => 'var(--fw-bg)',
        };
    }

    /** Addresses on this site lose their host: a drawing is shared, whatever address it was drawn under. */
    private static function portable(string $html): string
    {
        foreach (array_unique([rtrim(url('/'), '/'), rtrim((string) config('app.url'), '/')]) as $root) {
            if ($root !== '') {
                $path = (string) parse_url($root, PHP_URL_PATH);
                $html = str_replace(['="'.e($root).'/', '="'.e($root).'"'], ['="'.$path.'/', '="'.$path.'/"'], $html);
            }
        }

        return $html;
    }
}
