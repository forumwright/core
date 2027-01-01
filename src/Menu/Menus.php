<?php

namespace Forumwright\Menu;

use Forumwright\Access\AccessResolver;
use Forumwright\Models\User;
use Forumwright\Pages\Link;
use Forumwright\Pages\Pages;
use Forumwright\Settings\Settings;
use Forumwright\Support\HeaderNav;
use Forumwright\View\Icons;
use Illuminate\Database\Connection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The header's and the footer's own menus, arranged by the owner. Kept in one setting, which every page reads anyway, with
 * everything drawing needs. Until the owner arranges one there is nothing here, and HeaderNav shows the site's own places.
 *
 * An entry says what it leads to (place:groups, page:12, tag:4, group:7, course:3, section:5, ext:badges|badges.index, url),
 * or is a heading or a line. What leads somewhere goes away with it, and comes back in its place.
 *
 * @phpstan-import-type Fact from Things
 *
 * @phpstan-type Entry array{to: string, name?: string, first?: string, about?: string, icon?: string, who?: string, hidden?: bool, tab?: bool, button?: bool, room?: string, panel?: string, url?: string, fact?: Fact, kids?: list<array<string, mixed>>}
 * @phpstan-type Beside array{logo?: true, words?: string, last?: string}
 * @phpstan-type Menu array{list: list<Entry>, out: list<string>, beside?: Beside}
 * @phpstan-type Item array{label: string, url: string|null, active: bool, icon: string|null, on?: bool, kids?: list<array<string, mixed>>, line?: bool, wide?: bool, button?: bool, tab?: bool, room?: string, about?: string, at?: int}
 */
final class Menus
{
    public const KEY = 'menu';

    public const WHICH = ['header', 'footer'];

    /** More than anybody reads, and small enough to be read on every page. */
    private const MOST = 60;

    /** Letters of what stands beside the footer's links: a few words, and one line. The screen's fields end there, too. */
    public const WORDS = 300;

    public const LAST = 200;

    private const LINK = '/^(?:(?:page|tag|group|course|section):[1-9]\d{0,17}|ext:[a-z0-9][a-z0-9.\/_-]{0,99}\|[\w.-]{1,100}(?:\|\d{1,2})?)$/iD';

    private const WHO = '/^(?:guests|members|roles:\d{1,18}(?:,\d{1,18}){0,19}|group:\d{1,18})$/D';

    public function __construct(private readonly Settings $settings, private readonly Connection $db, private readonly Things $things, private readonly AccessResolver $access) {}

    /** @return Menu|null null: the owner never arranged this one */
    public function own(string $which): ?array
    {
        $menu = ((array) $this->settings->get(self::KEY, []))[$which] ?? null;

        return is_array($menu) ? self::whole($menu) : null;
    }

    /**
     * A menu as it was kept, or null when it isn't one.
     *
     * @param  array<array-key, mixed>  $menu
     * @return Menu|null
     */
    public static function whole(array $menu): ?array
    {
        $beside = is_array($menu['beside'] ?? null) ? self::besides($menu['beside']) : [];

        return is_array($menu['list'] ?? null) ? ['list' => $menu['list'], 'out' => (array) ($menu['out'] ?? [])] + ($beside === [] ? [] : ['beside' => $beside]) : null;
    }

    /**
     * What the site shows while the owner hasn't arranged anything, as entries: what arranging begins with.
     *
     * @return list<Entry>
     */
    public function plain(string $which): array
    {
        $to = fn (string $place): array => ['to' => 'place:'.$place];
        if ($which === 'footer') {
            return [$to('privacy')];
        }
        $index = $this->pages();
        $pages = [];
        foreach ($index['menu'] ?? [] as [, $slug]) {
            isset($index['map'][$slug]) && $pages[] = ['to' => 'page:'.$index['map'][$slug]];
        }
        $added = array_map(fn (string $link): array => ['to' => $link, 'room' => 'first'], HeaderNav::extensionLinks());
        $site = (string) config('forumwright.site_url') !== '';

        return [...($site ? [$to('features')] : []), ...array_map($to, ['discussions', 'groups', 'courses', 'kb']), ...$pages, ...$added, ...($site ? [$to('roadmap'), $to('founding')] : [])];
    }

    /**
     * Puts a menu live.
     *
     * @param  array<array-key, mixed>  $entries  as the screen sends them
     * @param  array<array-key, mixed>  $out  extensions' links the owner took out: any other that isn't in the menu joins at its end
     * @param  array<array-key, mixed>  $beside  what stands beside the footer's links
     */
    public function save(string $which, array $entries, array $out = [], array $beside = []): void
    {
        $menu = $this->checked($which, $entries, $out, $beside);
        $this->change(fn (array $menus): array => [$which => ['list' => $this->told($menu['list'], $this->things->look(self::links($menu['list'])), self::facts($menus))] + $menu] + $menus);
    }

    /**
     * What the screen sent, safe to keep, or an error that says what's wrong with it.
     *
     * @param  array<array-key, mixed>  $entries
     * @param  array<array-key, mixed>  $out
     * @param  array<array-key, mixed>  $beside
     * @return Menu
     */
    public function checked(string $which, array $entries, array $out = [], array $beside = []): array
    {
        /** @var list<Entry> $list */
        $list = $this->clean($which, $entries);
        $links = self::links($list);
        $beside = $which === 'footer' ? self::besides($beside) : [];

        return ['list' => $list, 'out' => array_values(array_unique(array_filter($out, fn (mixed $l): bool => is_string($l) && str_starts_with($l, 'ext:') && preg_match(self::LINK, $l) === 1 && ! in_array($l, $links, true))))]
            + ($beside === [] ? [] : ['beside' => $beside]);
    }

    /**
     * What stands beside the footer's links: the logo, a few words, and a last line. Only what's there is kept.
     *
     * @param  array<array-key, mixed>  $given
     * @return Beside
     */
    private static function besides(array $given): array
    {
        $lines = array_values(array_filter(array_map(fn (string $line): string => self::plainWords($line, self::WORDS), preg_split('/\R/u', is_string($given['words'] ?? null) ? mb_scrub($given['words']) : '') ?: []), fn (string $l): bool => $l !== ''));

        return array_filter(['logo' => ($given['logo'] ?? false) === true, 'words' => trim(mb_substr(implode("\n", array_slice($lines, 0, 6)), 0, self::WORDS)), 'last' => self::plainWords($given['last'] ?? null, self::LAST)], fn (bool|string $v): bool => $v !== '' && $v !== false);
    }

    /** One line of plain words: no control characters, and none that turn the direction of what follows. */
    private static function plainWords(mixed $v, int $most): string
    {
        return is_string($v) ? mb_substr(Str::squish((string) preg_replace('/[\p{Cc}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', ' ', mb_scrub($v))), 0, $most) : '';
    }

    /** @return Beside of the footer that's live */
    public function beside(): array
    {
        return $this->own('footer')['beside'] ?? [];
    }

    /**
     * What each entry leads to, "heading" and "line" among them.
     *
     * @param  array<array-key, mixed>  $list
     * @return list<string>
     */
    public static function links(array $list): array
    {
        return array_column(self::flat($list), 'to');
    }

    /** Where in the header's menu a link to this is: null when it isn't there, '' on top, or the name of its group. */
    public function where(string $link, ?User $for = null): ?string
    {
        foreach ($this->own('header')['list'] ?? [] as $entry) {
            if ($entry['to'] === $link) {
                return '';
            }
            if (in_array($link, array_column($entry['kids'] ?? [], 'to'), true)) {
                $unnamed = app(GroupNames::class)->unnamed($entry, $for);

                return ($entry['name'] ?? '') !== '' ? $entry['name'] : ($unnamed ? GroupNames::NONE : $this->lastName($entry));
            }
        }

        return null;
    }

    /**
     * The list with one more link: at its end, but before a button that stands last.
     *
     * @param  list<array<string, mixed>>  $list
     * @return list<array<string, mixed>>
     */
    public static function with(array $list, string $link): array
    {
        if (in_array($link, self::links($list), true)) {
            return $list;
        }
        $last = $list === [] ? [] : $list[count($list) - 1];
        array_splice($list, isset($last['button']) ? -1 : count($list), 0, [['to' => $link]]);

        return $list;
    }

    /**
     * The list without it. If it opened a group, the group stays, under its name.
     *
     * @param  list<array<string, mixed>>  $list
     * @return list<array<string, mixed>>
     */
    public static function without(array $list, string $link): array
    {
        $out = [];
        foreach ($list as $entry) {
            if (isset($entry['kids'])) {
                $entry['kids'] = self::without($entry['kids'], $link);
            }
            if ($entry['to'] === $link) {
                if (($entry['kids'] ?? []) === []) {
                    continue;
                }
                $entry = ['to' => 'heading', 'name' => ($entry['name'] ?? '') !== '' ? $entry['name'] : (string) ($entry['fact']['name'] ?? '…')] + array_diff_key($entry, ['fact' => 1, 'first' => 1]);
            }
            $out[] = $entry;
        }

        return $out;
    }

    /** Back to the beginning: the site shows what it shows by itself. */
    public function reset(string $which): void
    {
        $this->change(fn (array $menus): array => array_diff_key($menus, [$which => true]));
    }

    /** Something a link may lead to has changed: its name, its address, or who may open it. No link to that kind: no query. */
    public function refresh(string ...$kinds): void
    {
        $of = fn (array $menus): array => array_values(array_unique(array_filter(array_column(self::flat(array_merge(...array_values(array_map(fn (mixed $m): array => (array) ($m['list'] ?? []), $menus)))), 'to'), fn (string $l): bool => in_array(strstr($l, ':', true), $kinds, true))));
        if ($of((array) $this->settings->get(self::KEY, [])) === []) {
            return;
        }
        $this->change(function (array $menus) use ($of, $kinds): array {
            $facts = $this->things->look($of($menus));

            return array_map(fn (array $m): array => ['list' => $this->told($m['list'], $facts, self::facts($menus), $kinds)] + $m, $menus);
        });
    }

    /**
     * The menu as this person sees it: only what they may open, and no empty group, heading or line. What isn't for them
     * isn't in the page at all.
     *
     * @return list<Item>|null null: the owner never arranged this one
     */
    public function draw(string $which, ?User $me): ?array
    {
        $menu = $this->own($which);

        return $menu === null ? null : $this->drawn($which, $menu, $me, self::added($which, $me, $menu));
    }

    /**
     * The header's menu for somebody who isn't signed in, and nothing of an extension runs: for an error page.
     *
     * @return list<Item>|null
     */
    public function forStrangers(): ?array
    {
        $menu = $this->own('header');

        return $menu === null ? null : $this->drawn('header', $menu, null, []);
    }

    /**
     * A menu that isn't live, as this person would see it.
     *
     * @param  Menu  $menu
     * @param  list<int>  $in  groups they're taken to be in, whoever they are
     * @return list<Item>
     */
    public function tried(string $which, array $menu, ?User $me, array $in = []): array
    {
        return $this->drawn($which, $menu, $me, self::added($which, $me, $menu), $in);
    }

    /**
     * The entries with what they lead to, as it is now. What's gone is called what the live menu still knows it by.
     *
     * @param  list<array<string, mixed>>  $list
     * @return list<Entry>
     */
    public function known(string $which, array $list): array
    {
        $live = $this->own($which);

        return $this->told($list, $this->things->look(self::links($list)), $live === null ? [] : self::facts([$live]));
    }

    /**
     * What extensions add, for this person. The ones the owner took out aren't asked.
     *
     * @param  Menu  $menu
     * @return array<string, array{label: string, url: string, active: bool, icon: string|null}|false>
     */
    private static function added(string $which, ?User $me, array $menu): array
    {
        $all = HeaderNav::extensionLinks();
        // The footer has only the ones that were put there, and nothing runs for the others.
        $without = $which === 'footer' ? array_values(array_diff($all, self::links($menu['list']))) : $menu['out'];

        return $all === [] || $without === $all ? [] : HeaderNav::extensions($me, $without);
    }

    /**
     * @param  Menu  $menu
     * @param  array<string, array{label: string, url: string, active: bool, icon: string|null}|false>  $added
     * @param  list<int>|null  $in
     * @return list<Item>
     */
    private function drawn(string $which, array $menu, ?User $me, array $added, ?array $in = null): array
    {
        $list = $menu['list'];
        if ($which === 'header') {
            // An extension the owner hasn't placed yet: at the very end, so nothing that was arranged moves.
            $known = array_column(self::flat($list), 'to');
            foreach (array_keys($added) as $link) {
                in_array($link, $known, true) || $list[] = ['to' => $link];
            }
        }
        $reader = new Reader($me, $this->access, self::groupsAsked($list), $in);
        $items = [];
        foreach ($list as $at => $entry) {
            $item = $this->item($entry, $me, $reader, $added);
            if ($item !== null && ($item['url'] !== null || isset($item['kids']))) { // a word that opens nothing isn't shown
                $items[] = $item + ['at' => $at];
            }
        }

        return self::marked($items);
    }

    /**
     * @param  Entry  $entry
     * @param  array<string, array{label: string, url: string, active: bool, icon: string|null}|false>  $added
     * @return array<string, mixed>|null
     */
    private function item(array $entry, ?User $me, Reader $reader, array $added): ?array
    {
        if (($entry['hidden'] ?? false) || ! $reader->isMeant($entry['who'] ?? null)) {
            return null;
        }
        $to = $entry['to'];
        if ($to === 'line') {
            return ['label' => '', 'url' => null, 'active' => false, 'icon' => null, 'line' => true];
        }
        $found = $to === 'heading' ? null : $this->find($entry, $me, $reader, $added);
        if ($found === false) {
            return null; // not for them: they don't hear that it's there
        }
        $kids = $this->kids($entry['kids'] ?? [], $found !== null, $me, $reader, $added);
        if ($found === null && $to !== 'heading' && ($kids === [] || ! $this->mayBeNamed($entry))) {
            return null; // it's gone, or there's nothing there yet
        }
        $label = ($entry['name'] ?? '') !== '' ? $entry['name'] : ($found['label'] ?? $this->lastName($entry));
        $item = ['label' => $label, 'url' => $found['url'] ?? null, 'active' => $found['active'] ?? false, 'icon' => $entry['icon'] ?? $found['icon'] ?? ($to === 'heading' ? 'list' : null), 'rank' => $found['rank'] ?? 0]
            + array_intersect_key($entry, ['button' => 1, 'tab' => 1, 'room' => 1]);
        $about = ($entry['about'] ?? '') !== '' ? $entry['about'] : $entry['fact']['about'] ?? $found['about'] ?? '';
        if ($about !== '') {
            $item['about'] = $about;
        }
        if ($kids !== []) {
            // Pressing it opens the group. If it has a page of its own, that's the first line inside.
            $first = $found === null ? [] : [['label' => ($entry['first'] ?? '') !== '' ? $entry['first'] : (str_starts_with($to, 'place:') && ($entry['name'] ?? '') === '' ? Places::first(substr($to, 6)) : $label)] + array_diff_key($item, ['button' => 1, 'room' => 1]) + ['first' => true]];
            $item = ['url' => null, 'active' => false, 'kids' => [...$first, ...$kids]] + (($entry['panel'] ?? '') === 'wide' ? ['wide' => true] : []) + $item;
        }

        return $item;
    }

    /**
     * Where an entry leads right now: null when there's nothing there, false when it isn't for them.
     *
     * @param  Entry  $entry
     * @param  array<string, array{label: string, url: string, active: bool, icon: string|null}|false>  $added
     * @return array{label: string, url: string, active: bool, icon: string|null, rank: int, about?: string}|false|null
     */
    private function find(array $entry, ?User $me, Reader $reader, array $added): array|false|null
    {
        [$kind, $name] = explode(':', $entry['to'], 2) + [1 => ''];
        if ($kind === 'place') {
            $found = Places::find($name, $me);

            return $found === null ? null : $found + ['rank' => $name === 'home' ? 2 : 1];
        }
        if ($kind === 'ext') {
            $found = $added[$entry['to']] ?? null;

            return is_array($found) ? $found + ['rank' => 1] : $found;
        }
        if ($kind === 'url') {
            $url = Link::href($entry['url'] ?? '/');

            return ['label' => (string) preg_replace('~^(?:https?://|mailto:|tel:)~i', '', rtrim($entry['url'] ?? '', '/')), 'url' => $url, 'active' => ! ($outside = Link::outside($url)) && self::isHere((string) parse_url($url, PHP_URL_PATH)), 'icon' => $outside ? 'globe' : 'link', 'rank' => 2];
        }
        $fact = $entry['fact'] ?? [];
        if (isset($fact['gone']) || ! isset($fact['slug'])) {
            return null;
        }
        if (! $reader->mayOpen($entry)) {
            return false;
        }
        $route = Things::KINDS[$kind][0] ?? null;
        $url = $route === null ? url('/'.$fact['slug']) : route($route, $fact['slug']);

        return ['label' => (string) ($fact['name'] ?? ''), 'url' => $url, 'active' => self::isHere((string) parse_url($url, PHP_URL_PATH)), 'icon' => Things::KINDS[$kind][2] ?? null, 'rank' => 3];
    }

    /**
     * @param  list<array<string, mixed>>  $entries
     * @param  array<string, array{label: string, url: string, active: bool, icon: string|null}|false>  $added
     * @return list<array<string, mixed>>
     */
    private function kids(array $entries, bool $underPage, ?User $me, Reader $reader, array $added): array
    {
        $kids = [];
        foreach ($entries as $entry) {
            /** @var Entry $entry */
            $item = $this->item($entry, $me, $reader, $added);
            $item === null || $kids[] = $item;
        }
        $is = fn (?array $i): string => match (true) {
            $i === null => 'end', isset($i['line']) => 'line', $i['url'] === null => 'heading', default => 'link',
        };
        // A heading stands over links. A line stands between them, or under the group's own page.
        $out = [];
        foreach ($kids as $n => $kid) {
            $above = $is($out === [] ? null : $out[count($out) - 1]);
            if (match ($is($kid)) {
                'heading' => $is($kids[$n + 1] ?? null) === 'link', 'line' => $above === 'link' || ($above === 'end' && $underPage), default => true,
            }) {
                $out[] = $kid;
            }
        }
        while ($out !== [] && $is($out[count($out) - 1]) === 'line') {
            array_pop($out);
        }

        return $out;
    }

    /**
     * A wide panel's columns: a heading begins a new one. Four at most; what's more stands in the last, under its own heading.
     *
     * @param  list<array<string, mixed>>  $kids
     * @return list<list<array<string, mixed>>>
     */
    public static function columns(array $kids): array
    {
        $columns = [];
        foreach ($kids as $kid) {
            $heading = $kid['url'] === null && ! isset($kid['line']);
            if ($columns === [] || ($heading && count($columns) < 4)) {
                $columns[] = [];
            }
            if (! isset($kid['line']) || $columns[count($columns) - 1] !== []) {
                $columns[count($columns) - 1][] = $kid;
            }
        }

        return $columns;
    }

    /**
     * One link is marked as where they are: the one that says it best (a tag before Discussions). Its group is lit, too.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<Item>
     */
    private static function marked(array $items): array
    {
        $best = null;
        foreach ($items as $n => $item) {
            foreach ([-1 => $item] + ($item['kids'] ?? []) as $k => $i) {
                if ($i['active'] && ($best === null || $i['rank'] > $best[2])) {
                    $best = [$n, $k, $i['rank']];
                }
            }
        }
        $out = [];
        foreach ($items as $n => $item) {
            $item['active'] = $best !== null && $best[0] === $n && $best[1] === -1;
            foreach ($item['kids'] ?? [] as $k => $kid) {
                $item['kids'][$k] = ['active' => $best !== null && $best[0] === $n && $best[1] === $k] + array_diff_key($kid, ['rank' => 1]);
            }
            if (isset($item['kids'])) {
                $item['on'] = $best !== null && $best[0] === $n;
            }
            unset($item['rank']);
            $out[] = $item;
        }

        /** @var list<Item> $out */
        return $out;
    }

    private static function isHere(string $path): bool
    {
        $here = '/'.trim(rawurldecode((string) parse_url(request()->url(), PHP_URL_PATH)), '/').'/';
        $path = '/'.trim(rawurldecode($path), '/').'/';

        return $path === '//' ? $here === '//' : str_starts_with($here, $path);
    }

    /**
     * The name of something that's gone, over the links that are still there. Never one that not everybody could read, and
     * that goes for the owner's own word for it, too.
     *
     * @param  Entry  $entry
     */
    private function mayBeNamed(array $entry): bool
    {
        return str_starts_with($entry['to'], 'place:') || ($entry['fact']['guest'] ?? false) === true;
    }

    /** @param Entry $entry */
    private function lastName(array $entry): string
    {
        [$kind, $name] = explode(':', $entry['to'], 2) + [1 => ''];

        return $kind === 'place' ? Places::label($name) : (string) __((string) ($entry['fact']['name'] ?? ''));
    }

    /**
     * The entries with what they lead to written into them. Something that's gone keeps what was known about it, so it can
     * still be named to the owner; who may see that name stays as it was, too.
     *
     * @param  list<array<string, mixed>>  $list
     * @param  array<string, Fact>  $now
     * @param  array<string, Fact>  $before
     * @param  list<string>|null  $kinds  only these were looked up; null: all
     * @return list<Entry>
     */
    private function told(array $list, array $now, array $before, ?array $kinds = null): array
    {
        $out = [];
        foreach ($list as $entry) {
            $to = (string) $entry['to'];
            $kind = (string) strstr($to, ':', true);
            $was = $before[$to] ?? $entry['fact'] ?? null;
            if (isset(Things::KINDS[$kind]) && ($kinds === null || in_array($kind, $kinds, true))) {
                $fact = $now[$to] ?? ['gone' => 'deleted'];
                $entry['fact'] = isset($fact['gone']) ? ['gone' => $fact['gone']] + ($was ?? ['guest' => false] + $fact) : $fact;
            } elseif ($kind === 'ext') {
                $name = HeaderNav::extensionLinks(named: true)[$to] ?? null; // null: it's off, so what was known stays
                $entry['fact'] = $name === null ? $was ?? [] : ['name' => $name, 'guest' => is_array(HeaderNav::extensions(null)[$to] ?? null)];
            }
            if (isset($entry['kids'])) {
                $entry['kids'] = $this->told($entry['kids'], $now, $before, $kinds);
            }
            $out[] = $entry;
        }

        /** @var list<Entry> $out */
        return $out;
    }

    /**
     * What the screen sent, made safe to keep. Something that can't be kept is an error the owner sees, never a link that
     * quietly isn't there.
     *
     * @param  array<array-key, mixed>  $entries
     * @return list<array<string, mixed>>
     */
    private function clean(string $which, array $entries, bool $inside = false): array
    {
        if (! in_array($which, self::WHICH, true)) {
            throw new \InvalidArgumentException("There is no menu called {$which}.");
        }
        $no = fn (string $why) => throw ValidationException::withMessages(['menu' => $why]);
        $words = self::plainWords(...);
        $out = [];
        $button = false;
        foreach ($entries as $e) {
            $to = is_array($e) && is_string($e['to'] ?? null) ? $e['to'] : '';
            if ($to === 'line') {
                $inside || $no('A line stands between the links of a group.');
                $out[] = ['to' => 'line'];

                continue;
            }
            $known = in_array($to, ['heading', 'url'], true) || (str_starts_with($to, 'place:') && in_array(substr($to, 6), Places::ALL, true)) || preg_match(self::LINK, $to) === 1;
            $known || $no('One of the links leads to something this version doesn’t know.');
            $one = ['to' => $to, 'name' => $words($e['name'] ?? null, 40), 'first' => $words($e['first'] ?? null, 40), 'about' => $words($e['about'] ?? null, 80)];
            if ($to === 'heading' && $one['name'] === '') {
                $no('A heading needs a name.');
            }
            if ($to === 'url') {
                $one['url'] = Link::clean($e['url'] ?? null);
                if (preg_match('~^(?:/|https?:|mailto:|tel:)~i', $one['url']) !== 1) {
                    $no('That can’t be an address. It starts with https:// or, on your own site, with /.');
                }
            }
            if (is_string($e['icon'] ?? null) && isset(Icons::PATHS[$e['icon']])) { // without one it has the thing's own: a row in a list always has an icon
                $one['icon'] = $e['icon'];
            }
            if (($e['who'] ?? '') !== '') {
                is_string($e['who']) && preg_match(self::WHO, $e['who']) === 1 || $no('One of the links says who sees it in a way this version doesn’t know.');
                $one['who'] = $e['who'];
            }
            $kids = (array) ($e['kids'] ?? []);
            if ($kids !== []) {
                $inside && $no('A menu has two levels: a group can’t go into another one.');
                $one['kids'] = $this->clean($which, $kids, true);
            }
            $one['hidden'] = ($e['hidden'] ?? false) === true;
            $one['tab'] = $to === 'url' && ($e['tab'] ?? false) === true;
            if ($which === 'header' && ! $inside) {
                $one['room'] = in_array($e['room'] ?? null, ['first', 'last'], true) ? $e['room'] : '';
                $one['panel'] = $kids !== [] && ($e['panel'] ?? null) === 'wide' ? 'wide' : '';
                $one['button'] = ! $button && $kids === [] && $to !== 'heading' && ($e['button'] ?? false) === true;
                $button = $button || $one['button'];
            }
            $out[] = array_filter($one, fn (mixed $v): bool => $v !== '' && $v !== false && $v !== []);
        }
        $inside || count(self::flat($out)) <= self::MOST || $no('That’s more than '.self::MOST.' links. Take some out: every page carries them all.');

        return $out;
    }

    /** Always from the row as it is now: a renamed tag and an owner at work may come at the same moment. */
    private function change(callable $to): void
    {
        $this->db->transaction(function () use ($to): void {
            $row = $this->db->table('settings')->where('key', self::KEY)->lockForUpdate()->value('value');
            $was = is_string($row) ? (array) json_decode($row, true) : [];
            $menus = $to(array_intersect_key(array_filter($was, is_array(...)), array_flip(self::WHICH)));
            if ($menus === []) {
                $this->settings->forget(self::KEY);
            } elseif ($menus !== $was) {
                $this->settings->set(self::KEY, $menus);
            }
        });
    }

    /**
     * @param  array<array-key, mixed>  $menus
     * @return array<string, Fact>
     */
    private static function facts(array $menus): array
    {
        $facts = [];
        foreach ($menus as $menu) {
            foreach (self::flat((array) ($menu['list'] ?? [])) as $e) {
                isset($e['fact']) && $facts[$e['to']] = $e['fact'];
            }
        }

        return $facts;
    }

    /**
     * @param  array<array-key, mixed>  $list
     * @return list<array<string, mixed>>
     */
    private static function flat(array $list): array
    {
        $out = [];
        foreach ($list as $entry) {
            array_push($out, $entry, ...array_values((array) ($entry['kids'] ?? [])));
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $list
     * @return list<int> the groups somebody has to be in for one of these links
     */
    private static function groupsAsked(array $list): array
    {
        $ids = [];
        foreach (self::flat($list) as $e) {
            foreach ([$e['who'] ?? '', $e['fact']['for'] ?? '', ($e['fact']['private'] ?? false) ? $e['to'] : ''] as $of) {
                if (str_starts_with($of, 'group:')) {
                    $ids[] = (int) substr($of, 6);
                }
            }
        }

        return array_values(array_unique($ids));
    }

    /** @return array{map?: array<string, int>, menu?: list<array{0: string, 1: string, 2: string}>} */
    private function pages(): array
    {
        return (array) $this->settings->get(Pages::INDEX, []);
    }
}
