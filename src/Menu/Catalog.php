<?php

namespace Forumwright\Menu;

use Forumwright\Extensions\ExtensionManager;
use Forumwright\Knowledge\Articles;
use Forumwright\Models\Course;
use Forumwright\Models\Group;
use Forumwright\Models\KbArticle;
use Forumwright\Models\KbSection;
use Forumwright\Models\Page;
use Forumwright\Models\Tag;
use Forumwright\Models\User;
use Forumwright\Pages\OwnAddress;
use Forumwright\Pages\Pages;
use Forumwright\Settings\Settings;
use Forumwright\Support\HeaderNav;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Throwable;

/**
 * What the menu builder says about a link: what it's called, where it goes, why nobody sees it right now, and who else may
 * open it. And the search behind "Add". Only the builder asks, never a page.
 *
 * @phpstan-import-type Entry from Menus
 *
 * @phpstan-type Card array{kind: string, name: string, first?: string, line?: string, at?: string, icon: string, by?: string, state?: array{0: string, 1: string, 2: string}, only?: string, website?: true, url?: string}
 */
final class Catalog
{
    /** So many of each kind: whoever has more types a word. */
    private const SOME = 8;

    public function __construct(private readonly Settings $settings, private readonly GroupNames $names, private readonly Things $things, private readonly ExtensionManager $extensions, private readonly OwnAddress $own, private readonly Articles $articles) {}

    /**
     * @param  list<array<string, mixed>>  $list  entries with what's known about them (Menus::known)
     * @return array<string, Card> by link; headings, lines and addresses say it all themselves
     */
    public function cards(array $list, User $me): array
    {
        $cards = [];
        foreach ($this->names->leaveOut($list, $me) as $entry) {
            foreach ([$entry, ...($entry['kids'] ?? [])] as $e) {
                $card = isset($cards[$e['to']]) ? null : $this->card((string) $e['to'], (array) ($e['fact'] ?? []));
                $card === null || $cards[$e['to']] = $card;
            }
        }

        return $cards;
    }

    /**
     * What can go into a menu, by kind. An address of this site finds the thing it shows.
     *
     * @param  bool  $groups  only groups, for "Who sees it"
     * @return array{own: bool, kinds: list<array{kind: string, more: bool, links: array<string, Card>}>}
     */
    public function find(string $words, User $me, bool $groups = false): array
    {
        $words = trim(mb_substr($words, 0, 200));
        $path = $this->ownPath($words);
        if ($path !== null) {
            $link = $this->at($path, $me);
            $links = $link === null || ($groups && ! str_starts_with($link, 'group:')) ? [] : [$link];

            return ['own' => true, 'kinds' => $this->byKind($links === [] ? [] : [strstr($links[0], ':', true) => $links], [])];
        }
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $words).'%';
        $some = function (Builder $q, string $name) use ($like, $words): array {
            $words === '' || $q->whereLike($name, $like);

            return $q->limit(self::SOME + 1)->pluck('id')->all();
        };
        $fits = fn (string $name): bool => $words === '' || mb_stripos($name, $words) !== false;
        $places = array_filter(Places::ALL, fn (string $p): bool => $fits(Places::label($p)) && (! in_array($p, Places::ON_WEBSITE, true) || (string) config('forumwright.site_url') !== ''));
        $added = array_filter(HeaderNav::extensionLinks(named: true), fn (string $label): bool => $fits(trim((string) __($label))));
        $found = $groups ? [] : [
            'place' => array_map(fn (string $p): string => 'place:'.$p, $places),
            'page' => $some(Page::query()->where('kind', '<>', Page::HOME)->orderByDesc('id'), 'title'),
            'tag' => $some(Tag::query()->whereNull('moving_to')->orderBy('position')->orderBy('id'), 'name'),
            'group' => [],
            'course' => $some(Course::query()->orderByDesc('id'), 'title'),
            'section' => $some(KbSection::query()->orderBy('position')->orderBy('id'), 'name'),
            'ext' => array_keys($added),
        ];
        $found['group'] = $some($this->names->among(Group::query()->whereNull('course_id'), $me)->orderByDesc('members_count')->orderBy('id'), 'name');
        $more = $links = [];
        foreach ($found as $kind => $ids) {
            $more[$kind] = ! in_array($kind, ['place', 'ext'], true) && count($ids) > self::SOME;
            $links[$kind] = array_map(fn (int|string $id): string => is_int($id) ? $kind.':'.$id : $id, array_values($more[$kind] ? array_slice($ids, 0, self::SOME) : $ids));
        }

        return ['own' => false, 'kinds' => [...$this->byKind($links, $more), ...($groups || $words === '' ? [] : $this->articles($like))]];
    }

    /**
     * Articles everybody may read, only for whoever looks for one. In a menu they're an address: its number stays when an article is
     * renamed. One that isn't for everybody isn't offered, because the menu couldn't leave it out for the others.
     *
     * @return list<array{kind: string, more: bool, links: array<string, Card>}>
     */
    private function articles(string $like): array
    {
        $found = $this->settings->get('kb.readers', '') === '' ? [] : $this->articles->readable(null)->whereLike('title', $like)->orderBy('title')->limit(self::SOME + 1)->get(['id', 'title', 'section_id'])->all();
        $links = [];
        foreach (array_slice($found, 0, self::SOME) as $a) {
            /** @var KbArticle $a */
            $links['article:'.$a->id] = ['kind' => 'article', 'name' => $a->title, 'icon' => 'handbook', 'at' => self::short($a->url()), 'url' => (string) parse_url($a->url(), PHP_URL_PATH)];
        }

        return $links === [] ? [] : [['kind' => 'article', 'more' => count($found) > self::SOME, 'links' => $links]];
    }

    /**
     * @param  array<string, list<string>>  $links
     * @param  array<string, bool>  $more
     * @return list<array{kind: string, more: bool, links: array<string, Card>}>
     */
    private function byKind(array $links, array $more): array
    {
        $facts = $this->things->look(array_merge(...array_values($links)));
        $out = [];
        foreach ($links as $kind => $some) {
            $cards = array_filter(array_combine($some, array_map(fn (string $l): ?array => $this->card($l, $facts[$l] ?? []), $some)));
            $cards === [] || $out[] = ['kind' => $kind, 'more' => $more[$kind] ?? false, 'links' => $cards];
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $fact
     * @return Card|null
     */
    private function card(string $link, array $fact): ?array
    {
        [$kind, $name] = explode(':', $link, 2) + [1 => ''];

        return match (true) {
            $kind === 'place' => $this->place($name),
            $kind === 'ext' => $this->extension($link, $fact),
            isset(Things::KINDS[$kind]) => $this->thing($kind, $fact, $kind === 'page' ? $this->own->of((int) $name) : null),
            default => null,
        };
    }

    /** @return Card */
    private function place(string $name): array
    {
        $card = ['kind' => 'place', 'name' => Places::label($name), 'first' => Places::first($name), 'line' => Places::about($name), 'icon' => Places::ICONS[$name] ?? 'link'] + (in_array($name, Places::ON_WEBSITE, true) ? ['website' => true] : []);
        $found = Places::find($name, null);
        if ($found !== null) {
            return $card + ['at' => self::short($found['url'])];
        }

        return $card + match (true) {
            $name === 'kb' && $this->settings->get('kb.readers', 'everyone') !== 'everyone' => ['at' => self::short(route('forumwright.kb')), 'only' => 'Not for visitors'],
            $name === 'kb' => ['at' => self::short(route('forumwright.kb')), 'state' => ['wait', 'Waits for a first article', 'Nobody sees it yet, because there’s no article to read. It keeps its place here and shows up by itself.']],
            $name === 'courses' => ['at' => self::short(route('forumwright.courses')), 'state' => ['wait', 'Waits for a first course', 'Nobody sees it yet, because no course is published. It keeps its place here and shows up by itself.']],
            default => ['state' => ['wait', 'Has no address', 'It leads to the website of this community, and none is set.']],
        };
    }

    /**
     * @param  array<string, mixed>  $fact
     * @return Card
     */
    private function extension(string $link, array $fact): array
    {
        [$id] = explode('|', substr($link, 4));
        $label = HeaderNav::extensionLinks(named: true)[$link] ?? null;
        $by = null;
        foreach ($this->extensions->all() as $e) {
            $by = $e->id === $id ? $e : $by;
        }
        $found = $label === null ? null : (HeaderNav::extensions(null)[$link] ?? null);
        $url = $label === null ? null : route(explode('|', $link)[1]);

        return array_filter(['kind' => 'ext', 'name' => trim((string) __($label ?? (string) ($fact['name'] ?? $by->name ?? $id))), 'icon' => (is_array($found) ? $found['icon'] : null) ?? $by->icon ?? 'grid', 'by' => $by->name ?? $id,
            'at' => $url === null ? null : self::short($url), 'only' => $label !== null && ! is_array($found) ? 'Not for visitors' : null,
            'state' => $label !== null ? null : ['wait', 'Its extension is off', 'Nobody sees it while the extension is off. It keeps its place here and comes back by itself.'],
        ], fn (mixed $v): bool => $v !== null);
    }

    /**
     * @param  array<string, mixed>  $fact
     * @param  string|null  $own  where a built page is that has an address of its own
     * @return Card
     */
    private function thing(string $kind, array $fact, ?string $own = null): array
    {
        [$route, , $icon] = Things::KINDS[$kind];
        $gone = $fact['gone'] ?? (isset($fact['slug']) ? null : 'deleted');
        $slug = $fact['slug'] ?? null;
        $off = ['page' => ['wait', 'Not published', 'Nobody sees it while the page isn’t published. It keeps its place here and shows up by itself.'], 'course' => ['wait', 'Not published', 'Nobody sees it while the course isn’t published. It keeps its place here and shows up by itself.'], 'tag' => ['wait', 'Is being moved', 'Its discussions are moving to another tag right now.']];
        $only = match (true) {
            ($fact['guest'] ?? false) === true || $gone !== null => null,
            $kind === 'group' && ($fact['private'] ?? false) => 'Only its members see it',
            $kind === 'page' && ($fact['for'] ?? '') === 'members' => 'Only members see it',
            $kind === 'page' => 'Only one group sees it',
            default => 'Not for visitors',
        };

        return array_filter(['kind' => $kind, 'name' => (string) ($fact['name'] ?? '…'), 'line' => (string) ($fact['about'] ?? ''), 'icon' => $icon, 'only' => $only, 'website' => $own === null ? null : true,
            'at' => $slug === null || ($fact['unnamed'] ?? false) ? null : self::short($own ?? ($route === null ? url('/'.$slug) : route($route, $slug))),
            'state' => match ($gone) {
                null => null, 'deleted' => ['bad', 'Deleted. Nobody sees it', 'It’s gone for good. Take it out, or leave it: nobody but you sees that it was here.'], default => $off[$kind] ?? ['wait', 'Not there right now', 'It keeps its place here and shows up by itself.'],
            }], fn (mixed $v): bool => $v !== null);
    }

    /** What an address of this site shows, if that can be linked by name. */
    private function at(string $path, User $me): ?string
    {
        $bare = trim((string) parse_url($path, PHP_URL_PATH), '/');
        $page = ((array) ($this->settings->get(Pages::INDEX, [])['map'] ?? []))[rawurldecode($bare)] ?? null;
        if (is_int($page)) {
            return 'page:'.$page;
        }
        try {
            $route = Route::getRoutes()->match(Request::create('/'.$bare));
        } catch (Throwable) {
            return null; // nothing is there, or only for sending something
        }
        $name = (string) $route->getName();
        $slug = (string) (array_values($route->parameters())[0] ?? '');
        foreach (HeaderNav::extensionLinks() as $link) {
            if (explode('|', $link)[1] === $name) {
                return $link;
            }
        }
        $id = match ($name) {
            'forumwright.tags.show' => Tag::query()->where('slug', $slug)->value('id'), 'forumwright.groups.show' => $this->names->among(Group::query()->whereNull('course_id'), $me)->where('slug', $slug)->value('id'),
            'forumwright.courses.show' => Course::query()->where('slug', $slug)->value('id'), 'forumwright.kb.section' => KbSection::query()->where('slug', $slug)->value('id'), default => null,
        };
        if ($id !== null) {
            return array_search($name, array_column(array_map(fn (string $k, array $v): array => [$k, $v[0]], array_keys(Things::KINDS), Things::KINDS), 1, 0), true).':'.$id;
        }
        $place = str_starts_with($name, 'forumwright.') ? substr($name, 12) : '';

        return in_array($place, ['home', 'discussions', 'groups', 'courses', 'kb', 'search', 'privacy'], true) ? 'place:'.$place : null;
    }

    /** The path, when these words are an address on this site. */
    private function ownPath(string $words): ?string
    {
        if (str_starts_with($words, '/') && ! str_starts_with($words, '//')) {
            return $words;
        }
        $host = parse_url(preg_match('~^https?://~i', $words) === 1 ? $words : 'https://'.$words, PHP_URL_HOST);
        $own = [parse_url((string) config('app.url'), PHP_URL_HOST), request()->getHost()];

        return is_string($host) && str_contains($words, $host) && in_array(strtolower($host), array_map(strtolower(...), array_filter($own, is_string(...))), true)
            ? '/'.ltrim((string) preg_replace('~^(?:https?://)?[^/]+~i', '', $words), '/') : null;
    }

    private static function short(string $url): string
    {
        return (string) preg_replace('~^https?://~i', '', $url);
    }
}
