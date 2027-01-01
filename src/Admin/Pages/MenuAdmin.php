<?php

namespace Forumwright\Admin\Pages;

use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Forumwright\Access\Approvals;
use Forumwright\Admin\Concerns\ChangesTheSite;
use Forumwright\Admin\Hero;
use Forumwright\Door\Door;
use Forumwright\Members\Zones;
use Forumwright\Menu\Catalog;
use Forumwright\Menu\DraftMoved;
use Forumwright\Menu\Drafts;
use Forumwright\Menu\GroupNames;
use Forumwright\Menu\Menus;
use Forumwright\Menu\Pretend;
use Forumwright\Menu\Room;
use Forumwright\Menu\Website;
use Forumwright\Models\Group;
use Forumwright\Models\Role;
use Forumwright\Models\User;
use Forumwright\Pages\OwnAddress;
use Forumwright\Settings\Settings;
use Forumwright\Settings\Theme;
use Forumwright\Support\HeaderNav;
use Forumwright\View\Icons;
use Illuminate\Validation\ValidationException;

/**
 * The menu builder. The list is arranged in the browser (resources/js/menu-builder.js); after each change it comes here, is
 * checked and kept as the draft, and goes back with what it means: names, reasons, and where the room ends. Nobody else sees
 * anything until it's put live.
 *
 * @phpstan-import-type Both from Drafts
 */
final class MenuAdmin extends Page
{
    use ChangesTheSite;

    /** So many groups stand in "Who sees it". The others are searched for. */
    private const GROUPS = 50;

    /** What an owner can pick from. A link has the icon of what it leads to until then. */
    private const ICONS = ['chat', 'users', 'heart', 'star', 'sparkle', 'calendar', 'clock', 'pin', 'image', 'video', 'book', 'handbook', 'cap', 'wrench', 'music', 'gamepad', 'leaf', 'shield', 'flag', 'globe', 'help', 'info', 'map', 'medal', 'mail', 'bell', 'cart', 'home', 'search', 'lock', 'check', 'page'];

    protected string $view = 'forumwright::admin.menu';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedBars3;

    /** The Appearance page's "Menu" tab, not an item of its own. */
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $navigationLabel = 'Menu';

    protected static ?string $title = 'Appearance';

    protected static ?string $slug = 'appearance/menu';

    /**
     * Every change comes here.
     *
     * @param  array<array-key, mixed>  $menus
     * @return array<string, mixed>
     */
    public function keepDraft(array $menus, int $turn): array
    {
        try {
            $drafts = app(Drafts::class);

            return ['turn' => $drafts->keep($this->me(), array_intersect_key($menus, array_flip(Menus::WHICH)) + $drafts->open()['menus'], $turn)] + $this->seen();
        } catch (DraftMoved $e) {
            return $this->moved($e);
        } catch (ValidationException $e) {
            $this->skipRender();

            return ['wrong' => $e->validator->errors()->first()];
        }
    }

    /** @return array<string, mixed> */
    public function putLive(int $turn): array
    {
        try {
            app(Drafts::class)->publish($this->me(), $turn);
        } catch (DraftMoved $e) {
            return $this->moved($e);
        }

        return $this->start();
    }

    /** @return array<string, mixed> */
    public function throwAway(int $turn): array
    {
        try {
            app(Drafts::class)->drop($turn);
        } catch (DraftMoved $e) {
            return $this->moved($e);
        }

        return $this->start();
    }

    /** @return array<string, mixed> the draft as it is now, for whoever heard that somebody else changed it */
    public function openAgain(): array
    {
        return $this->start();
    }

    /** @return array<string, mixed> */
    public function findLinks(string $words, bool $groups = false): array
    {
        $this->skipRender();

        return app(Catalog::class)->find($words, $this->me(), $groups);
    }

    /** @return list<array{id: int, when: string, by: string, links: int}> */
    public function earlierMenus(): array
    {
        $this->skipRender();

        return array_map(fn (array $v): array => ['id' => $v['id'], 'when' => Zones::atSite($v['at'])->isoFormat('LLL'), 'by' => $v['by'] ?? 'Somebody who left', 'links' => $v['links']], app(Drafts::class)->earlier());
    }

    /** @return array<string, mixed>|null one that was live, or with 0 the one Forumwright came with */
    public function earlierMenu(int $id): ?array
    {
        $this->skipRender();
        $menus = $id === 0 ? ['header' => null, 'footer' => null] : app(Drafts::class)->version($id);

        return $menus === null ? null : $this->entries($menus);
    }

    protected function getViewData(): array
    {
        return ['hero' => $this->hero(), 'start' => $this->start() + $this->words()];
    }

    /** @return array<string, mixed> the draft or what's live, with everything the screen shows about it */
    private function start(): array
    {
        $drafts = app(Drafts::class);
        $now = $drafts->open();
        $live = $this->entries($drafts->live());
        $draft = $this->entries($now['menus']);
        $seen = $this->seen();

        return ['turn' => $now['turn'], 'by' => $now['by'], 'at' => $now['at']?->toIso8601String(), 'live' => $live['menus'], 'menus' => $draft['menus'], 'whom' => $draft['whom'] + $live['whom'], 'cards' => $seen['cards'] + $draft['cards'] + $live['cards']] + $seen;
    }

    /**
     * Menus as the screen lists them: Forumwright's own as entries too, and an extension's link that nobody placed yet at the end, as new.
     *
     * @param  Both  $menus
     * @return array{menus: array<string, array{own: bool, list: list<array<string, mixed>>, out: list<string>, beside: object}>, cards: array<string, mixed>, whom: array<string, string>}
     */
    private function entries(array $menus): array
    {
        $m = app(Menus::class);
        $live = $m->own('header');
        $new = $live === null ? [] : array_values(array_diff(HeaderNav::extensionLinks(), Menus::links($live['list']), $live['out']));
        $out = $cards = $whom = $lists = $groups = [];
        foreach (Menus::WHICH as $which) {
            $menu = $menus[$which];
            $list = $menu['list'] ?? $m->plain($which);
            foreach ($menu === null || $which === 'footer' ? [] : array_diff(HeaderNav::extensionLinks(), Menus::links($list), $menu['out']) as $link) {
                $list[] = ['to' => $link];
            }
            $list = $m->known($which, $list);
            $cards += app(Catalog::class)->cards($list, $this->me());
            $lists[] = $list;
            $bare = fn (array $e): array => array_diff_key($e, ['fact' => 1, 'kids' => 1]) + ($which === 'header' && in_array($e['to'], $new, true) ? ['new' => true] : []);
            $out[$which] = ['own' => $menu !== null, 'list' => array_map(fn (array $e): array => $bare($e) + ['kids' => array_map($bare, $e['kids'] ?? [])], $list), 'out' => $menu['out'] ?? [], 'beside' => (object) ($menu['beside'] ?? [])];
        }

        array_walk_recursive($lists, function (mixed $v, int|string $k) use (&$groups): void {
            $k === 'who' && str_starts_with((string) $v, 'group:') && $groups[] = (int) substr((string) $v, 6);
        });
        $named = app(GroupNames::class)->named($groups, $this->me());
        foreach ($groups as $id) {
            $whom['group:'.$id] = isset($named[$id]) ? self::group($named[$id]) : 'A deleted group';
        }

        return ['menus' => $out, 'cards' => $cards, 'whom' => $whom];
    }

    /**
     * What the draft comes to: how much of it everybody sees who may come in, and where the room ends.
     *
     * @return array{cards: array<string, mixed>, links: int, top: int, fits: int, over: array<int, list<int>>, as: array<string, string>}
     */
    private function seen(): array
    {
        $m = app(Menus::class);
        ['header' => $menu, 'footer' => $foot] = app(Drafts::class)->open()['menus'];
        $list = $m->known('header', $menu['list'] ?? $m->plain('header'));
        $foot = $m->known('footer', $foot['list'] ?? $m->plain('footer'));
        $everyone = app(Door::class)->everyone();
        $items = $m->tried('header', ['list' => $list, 'out' => $menu['out'] ?? []], $everyone);
        $beside = HeaderNav::beside((string) app(Settings::class)->get('site.name', config('app.name')), $everyone !== null, $everyone === null && app(Approvals::class)->signUpsOpen() ? HeaderNav::joinWord() : null);
        $over = [];
        foreach (Room::WINDOWS as $window) {
            $over[$window] = array_map(fn (int $n): int => $items[$n]['at'] ?? -1, Room::over($items, $window, $beside));
        }
        $links = array_sum(array_map(fn (array $i): int => 1 + count(array_filter($i['kids'] ?? [], fn (array $k): bool => $k['url'] !== null)), $items));

        return ['cards' => app(Catalog::class)->cards([...$list, ...$foot], $this->me()), 'links' => $links, 'top' => count($items), 'fits' => count($items) - count($over[Room::WINDOWS[0]]), 'over' => $over, 'as' => Pretend::choices([...$list, ...$foot], $this->me())];
    }

    /** @return array<string, mixed> what doesn't change while the screen is open */
    private function words(): array
    {
        $roles = Role::query()->whereNull('auto')->where('grants_all', false)->orderBy('position')->pluck('name', 'id');
        $groups = app(GroupNames::class)->among(Group::query()->whereNull('course_id'), $this->me())->orderByDesc('members_count')->orderBy('id')->limit(self::GROUPS + 1)->pluck('name', 'id');

        $bare = fn (string $url): string => (string) preg_replace('~^https?://~i', '', rtrim($url, '/'));

        return [
            'words' => __('forumwright::menu.ed'), 'icons' => Icons::PATHS, 'offered' => self::ICONS, 'picture' => route('forumwright.menu.picture'),
            'logo' => app(Theme::class)->hasOwnLogo(), 'most' => [Menus::WORDS, Menus::LAST],
            // The website beside this community, and where else this footer stands: under built pages with an address of their own.
            'website' => route('forumwright.menu.website'), 'sites' => array_map(fn (string $s): string => (string) preg_replace('~^www\.~', '', $bare($s)), app(Website::class)->sites()),
            'same' => array_values(array_unique(array_map(fn (string $at): string => $bare(OwnAddress::origin($at)), array_keys(app(OwnAddress::class)->all())))),
            'who' => ['' => 'Everybody who may open it', 'guests' => 'Visitors only', 'members' => 'Members only'] + $roles->mapWithKeys(fn (string $n, int $id): array => ['roles:'.$id => 'Role: '.$n])->all() + $groups->take(self::GROUPS)->mapWithKeys(fn (string $n, int $id): array => ['group:'.$id => self::group($n)])->all(),
            'more' => $groups->count() > self::GROUPS,
            'host' => $bare((string) config('app.url')), 'widths' => Room::WINDOWS,
        ];
    }

    private static function group(string $name): string
    {
        return $name === GroupNames::NONE ? $name : 'Group: '.$name;
    }

    /** @return array{moved: array{by: string, turn: int}} */
    private function moved(DraftMoved $e): array
    {
        $this->skipRender();

        return ['moved' => ['by' => $e->by ?? 'Somebody', 'turn' => $e->turn]];
    }

    private function hero(): Hero
    {
        $drafts = app(Drafts::class);
        $trying = $drafts->open()['turn'] > 0;
        $own = array_filter($drafts->live()) !== [];
        $seen = $this->seen();
        $new = count(array_filter($this->entries($drafts->open()['menus'])['menus']['header']['list'], fn (array $e): bool => $e['new'] ?? false));
        $waits = count(array_filter($seen['cards'], fn (array $c): bool => isset($c['state'])));

        return new Hero($trying ? 'needs' : 'site', 'bars-3', $trying ? 'You’re trying something' : ($own ? 'Your own menu is live' : 'Forumwright’s own menu'),
            $trying ? 'Look at it from every side. Everyone sees it when you put it live.' : 'Drag, nest and rename. Nothing changes for others until you say so.',
            chip: $trying ? ['wait', 'Only you see this'] : ['ok', 'Live'],
            rings: [
                ['v' => $seen['links'], 't' => ($seen['links'] === 1 ? 'link' : 'links').' for a '.(app(Door::class)->closed() ? 'new member' : 'visitor')],
                ['v' => $seen['fits'].'/'.$seen['top'], 't' => $seen['fits'] === $seen['top'] ? 'all fit at 1280' : 'fit at 1280', 'c' => $seen['fits'] === $seen['top'] ? 'ok' : 'wait', 'p' => $seen['top'] === 0 ? 100 : (int) round(100 * $seen['fits'] / $seen['top'])],
                $new > 0 ? ['v' => $new, 't' => 'new from an extension', 'c' => 'wait'] : ['v' => $waits, 't' => $waits === 1 ? 'waits to be shown' : 'wait to be shown', 'c' => $waits > 0 ? 'wait' : 'off'],
            ]);
    }

    private function me(): User
    {
        $me = auth()->user();
        abort_unless($me instanceof User, 403);

        return $me;
    }
}
