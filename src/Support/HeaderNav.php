<?php

namespace Forumwright\Support;

use Forumwright\Door\Door;
use Forumwright\Menu\Menus;
use Forumwright\Menu\Places;
use Forumwright\Menu\Room;
use Forumwright\Models\Course;
use Forumwright\Models\User;
use Forumwright\Pages\Pages;
use Forumwright\Settings\Settings;
use Forumwright\Settings\Theme;
use Forumwright\View\Slots;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * The header's links. A site with a product website (FW_SITE_URL, like community.forumwright.com) shows the
 * same links as that website, so the two read as one place; any other install shows only its own. An owner who arranged a
 * menu of their own (Forumwright\Menu\Menus) gets that one instead.
 */
final class HeaderNav
{
    /** Whether any course is published: a site setting kept by Courses::publish, so the header costs no query. */
    public static function hasCourses(): bool
    {
        return (bool) app(Settings::class)->get('courses.any_published', false);
    }

    /** What the owner calls the knowledge base ("Help", "Guides"). */
    public static function knowledgeName(): string
    {
        return trim((string) app(Settings::class)->get('kb.name', '')) ?: __('forumwright::knowledge.name');
    }

    /** More than these don't fit in the row: extensions' links go under "More" then. */
    private const ROOM = 7;

    private const ADDED = 'forumwright.menu.added';

    /** @param array{label: string, route: string, when: (\Closure(?User): bool)|null, icon: string|null, owner: string} $link from an extension */
    public static function add(array $link): void
    {
        app()->instance(self::ADDED, [...(app()->bound(self::ADDED) ? (array) app(self::ADDED) : []), $link]);
    }

    /**
     * Extensions' links, each by a name that stays the same: ext:badges|badges.index. A link whose route isn't there is left out.
     *
     * @return array<string, array{label: string, route: string, when: (\Closure(?User): bool)|null, icon: string|null, owner: string}>
     */
    private static function registered(): array
    {
        $out = [];
        /** @var array{label: string, route: string, when: (\Closure(?User): bool)|null, icon: string|null, owner: string} $link */
        foreach (app()->bound(self::ADDED) ? (array) app(self::ADDED) : [] as $link) {
            if (Route::has($link['route'])) {
                for ($n = 1, $name = 'ext:'.$link['owner'].'|'.$link['route']; isset($out[$n === 1 ? $name : $name.'|'.$n]); $n++);
                $out[$n === 1 ? $name : $name.'|'.$n] = $link;
            }
        }

        return $out;
    }

    /** @return ($named is true ? array<string, string> : list<string>) their names here, or with the words (or key) each one is called by */
    public static function extensionLinks(bool $named = false): array
    {
        return $named ? array_map(fn (array $link): string => $link['label'], self::registered()) : array_keys(self::registered());
    }

    /**
     * @param  list<string>  $without  these aren't asked
     * @return array<string, array{label: string, url: string, active: bool, icon: string|null}|false> false: not for this person
     */
    public static function extensions(?User $me, array $without = []): array
    {
        $out = [];
        foreach (array_diff_key(self::registered(), array_flip($without)) as $name => $link) {
            try {
                if ($link['when'] !== null && ! ($link['when'])($me)) {
                    $out[$name] = false;

                    continue;
                }
                $label = trim((string) __($link['label']));
                $out[$name] = ['label' => $label, 'url' => route($link['route']), 'active' => request()->routeIs($link['route'], str_contains($link['route'], '.') ? Str::beforeLast($link['route'], '.').'.*' : $link['route']), 'icon' => $link['icon']];
            } catch (Throwable $e) {
                $out[$name] = false;
                report(new RuntimeException("The menu link of {$link['owner']} failed: ".$e->getMessage(), previous: $e));
            }
        }

        return $out;
    }

    /**
     * The menu as somebody who isn't signed in sees it, for an error page: the owner's own if there's one, or the forum's places.
     * Only settings are read, nobody is asked who they are, and nothing of an extension runs. A group is its own page here, or
     * what stands under its heading.
     *
     * @return list<array{0: string, 1: string, 2: string|null}> name, address, icon
     */
    public static function forStrangers(): array
    {
        try {
            $own = app(Menus::class)->forStrangers();
        } catch (Throwable) {
            $own = null; // a menu is never why an error page doesn't open
        }
        if ($own !== null) {
            $links = [];
            foreach ($own as $item) {
                $kids = array_values(array_filter($item['kids'] ?? [], fn (array $k): bool => $k['url'] !== null));
                foreach ($kids === [] ? [$item] : (isset($kids[0]['first']) ? [['label' => $item['label'], 'icon' => $item['icon']] + $kids[0]] : $kids) as $link) {
                    $links[] = [$link['label'], (string) $link['url'], $link['icon']];
                }
            }

            return array_slice($links, 0, self::ROOM);
        }
        $links = array_map(fn (string $place): ?array => Places::find($place, null), ['discussions', 'groups', 'courses', 'kb']);

        return [...array_map(fn (array $l): array => [$l['label'], $l['url'], $l['icon']], array_values(array_filter($links))), ...array_map(fn (array $page): array => [$page[0], url('/'.$page[1]), 'page'], app(Pages::class)->menu(null))];
    }

    /** @return list<array{label: string, url: string|null, active: bool, icon: string|null, more?: bool, kids?: list<array<string, mixed>>, on?: bool}> */
    public static function items(): array
    {
        return self::own() ?? self::byItself();
    }

    /** @return list<array{label: string, url: string|null, active: bool, icon: string|null, kids?: list<array<string, mixed>>, on?: bool}>|null the owner's menu as this person sees it, if there's one */
    public static function own(): ?array
    {
        return self::drawn('header');
    }

    /** @return list<array<string, mixed>>|null the owner's own footer; null: only "Privacy", as on every new site, and for somebody outside a closed community */
    public static function foot(): ?array
    {
        return app(Door::class)->outside() ? null : self::drawn('footer');
    }

    /**
     * What the owner put beside the footer's links: the logo, a few words, the last line. Somebody outside a closed community
     * gets it only around a page that's open to everybody.
     *
     * @return array{logo?: true, words?: string, last?: string}
     */
    public static function besideFoot(bool $open = false): array
    {
        try {
            return $open || ! app(Door::class)->outside() ? app(Menus::class)->beside() : [];
        } catch (Throwable $e) {
            report($e);

            return [];
        }
    }

    /** @return list<array<string, mixed>>|null */
    private static function drawn(string $which): ?array
    {
        try {
            return app(Menus::class)->draw($which, self::me());
        } catch (Throwable $e) {
            report($e);

            return null; // a menu is never why a page doesn't open
        }
    }

    /**
     * Beside the sign-in form there's room for one line: the owner's links that stand in the footer's line, and always "Privacy".
     *
     * @return list<array<string, mixed>>
     */
    public static function atTheDoor(): array
    {
        $line = array_values(array_filter(self::foot() ?? [], fn (array $item): bool => ! isset($item['kids'])));

        return in_array(route('forumwright.privacy'), array_column($line, 'url'), true) ? $line : [...$line, ...self::oneLine()];
    }

    /**
     * What stands at the bottom without a footer to show: "Privacy". Outside a closed community also the pages the owner
     * opened to strangers AND put into the footer's line, an imprint for example. One of the two alone shows nothing.
     *
     * @param  bool|null  $outside  the door says so itself; everywhere else it's known
     * @return list<array<string, mixed>>
     */
    public static function oneLine(?bool $outside = null): array
    {
        return [...($outside ?? app(Door::class)->outside() ? self::opened() : []), ['label' => __('forumwright::legal.privacy'), 'url' => route('forumwright.privacy'), 'active' => false]];
    }

    /** @return list<array<string, mixed>> */
    private static function opened(): array
    {
        try {
            $pages = [];
            foreach (app(Menus::class)->own('footer')['list'] ?? [] as $entry) {
                if (str_starts_with($entry['to'], 'page:') && ! isset($entry['kids'])) {
                    $pages[(int) substr($entry['to'], 5)] = $entry;
                }
            }
            $open = $pages === [] ? [] : app(Pages::class)->open()->whereKey(array_keys($pages))->where('open_when_closed', true)->pluck('id')->flip()->all();

            // Only these are drawn, so nothing of an extension runs here.
            return $open === [] ? [] : app(Menus::class)->tried('footer', ['list' => array_values(array_intersect_key($pages, $open)), 'out' => []], null);
        } catch (Throwable $e) {
            report($e);

            return []; // never why the door doesn't open
        }
    }

    /** How much of the header's row the rest of it takes, in pixels. $bare: without what extensions add. */
    public static function beside(string $site, bool $member, ?string $join, bool $short = false, bool $lock = false, bool $bare = false): float
    {
        $slots = app(Slots::class);

        return Room::beside($site, app(Theme::class)->logoWidth(), $member, __('forumwright::auth.sign_in'), $join, ($bare ? 0 : (int) $slots->has('layout.header.start') + (int) $slots->has('layout.header.end')) + (int) $lock, $short);
    }

    /** Closed to visitors for good: whoever runs the site sees a small lock beside the name. */
    public static function locked(): bool
    {
        return self::me() !== null && app(Door::class)->state() === Door::MEMBERS && self::me()->can('settings.manage');
    }

    /** What the button to join is called. */
    public static function joinWord(): string
    {
        $stage = (string) config('forumwright.stage');

        return in_array($stage, ['alpha', 'beta', 'rc'], true) ? __('forumwright::ui.join_stage_'.$stage) : __('forumwright::auth.join');
    }

    private static function me(): ?User
    {
        $me = auth()->user();

        return $me instanceof User ? $me : null;
    }

    /** @return list<array{label: string, url: string, active: bool, icon: string|null, more?: bool}> without a menu of the owner's; icon: in the Menu on phones; more: under "More", there's no room in the row */
    public static function byItself(): array
    {
        $me = self::me();
        $forum = array_values(array_filter(array_map(fn (string $place): ?array => Places::find($place, $me), ['discussions', 'groups', 'courses', 'kb'])));
        // Built pages in the menu, each only for who may open it.
        foreach (app(Pages::class)->menu($me) as [$name, $slug]) {
            $forum[] = ['label' => $name, 'url' => url('/'.$slug), 'active' => request()->is($slug), 'icon' => 'page'];
        }
        $added = array_values(array_filter(self::extensions($me)));
        [$features, $roadmap, $founding] = array_map(fn (string $place): ?array => Places::find($place, $me), ['features', 'roadmap', 'founding']);
        if ($features === null || $roadmap === null || $founding === null) {
            return [...$forum, ...self::fit($added, self::ROOM - count($forum))];
        }

        return [$features, ...$forum, ...self::fit($added, self::ROOM - count($forum) - 3), $roadmap, $founding];
    }

    /**
     * @param  list<array{label: string, url: string, active: bool, icon: string|null}>  $links
     * @return list<array{label: string, url: string, active: bool, icon: string|null, more?: bool}>
     */
    private static function fit(array $links, int $room): array
    {
        $shown = count($links) <= $room ? count($links) : max(0, $room - 1); // "More" needs a place too

        return array_map(fn (array $link, int $i): array => $i < $shown ? $link : $link + ['more' => true], $links, array_keys($links));
    }
}
