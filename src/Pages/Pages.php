<?php

namespace Forumwright\Pages;

use Forumwright\Access\AuditLog;
use Forumwright\Door\Door;
use Forumwright\Menu\Drafts;
use Forumwright\Menu\Menus;
use Forumwright\Models\Group;
use Forumwright\Models\GroupMember;
use Forumwright\Models\Page;
use Forumwright\Models\PagePicture;
use Forumwright\Models\PageVersion;
use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Forumwright\Support\Pro;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Built pages: saving a draft, publishing it, taking it down, going back to a version, and which page an address or
 * the front page shows. What's published is also kept in one site setting, so the menu, an address that isn't a page
 * and a site without pages cost no query.
 */
final class Pages
{
    /** {map: {slug: id}, old: {slug: id}, menu: [[name, slug, audience]], home: id|null, next: time|null} */
    public const INDEX = 'pages.index';

    /** The Pro feature: any number of pages, the Pro blocks, the Design tab, looks, audiences and dates. */
    public const PRO = 'page_builder';

    public const MAX_BLOCKS = 60;

    /** Half a megabyte of blocks: far more than any page needs, and a stop for a script. */
    public const MAX_SIZE = 524288;

    public const VERSIONS = 10;

    public const VERSIONS_PRO = 50;

    /** Replaced drafts kept beside them. */
    private const DRAFTS = 5;

    /** Someone who hasn't saved or looked for this long isn't editing any more. */
    public const EDITING_SECONDS = 45;

    public const AUDIENCES = ['everyone', 'members', 'group'];

    /** @var list<\Illuminate\Routing\Route>|null */
    private ?array $answering = null;

    public function __construct(private readonly Settings $settings, private readonly Connection $db, private readonly BlockRegistry $registry, private readonly Renderer $renderer, private readonly Pro $pro, private readonly AuditLog $log) {}

    /** @return array{map: array<string, int>, old: array<string, int>, menu: list<array{0: string, 1: string, 2: string}>, home: int|null, next: int|null} */
    public function index(): array
    {
        return (array) $this->settings->get(self::INDEX, []) + ['map' => [], 'old' => [], 'menu' => [], 'home' => null, 'next' => null];
    }

    /** The home page's id when '/' shows it to this visitor, else null. */
    public function front(?User $viewer): ?int
    {
        if (app(Door::class)->outside()) {
            return $this->window();
        }
        if ($this->settings->get('site.home') !== 'page') {
            return null;
        }

        return $viewer !== null && $this->settings->get('site.home_members', 'discussions') !== 'page' ? null : $this->index()['home'];
    }

    /** @return Builder<Page> the live pages that are meant for everybody */
    public function open(): Builder
    {
        return Page::query()->whereNotNull('published_at')->where('audience', 'everyone');
    }

    /** The home page a closed community shows to strangers, if its owner wants that. */
    public function window(): ?int
    {
        $id = app(Door::class)->showsHome() ? $this->index()['home'] : null;

        return $id !== null && $this->open()->whereKey($id)->exists() ? $id : null;
    }

    /**
     * The built pages this person's menu shows. Only one for a single group asks the database.
     *
     * @return list<array{0: string, 1: string}>
     */
    public function menu(?User $viewer): array
    {
        $groups = null;
        $menu = [];
        foreach ($this->index()['menu'] as [$name, $slug, $for]) {
            $shows = $for === 'everyone' || ($for === 'members' && self::member($viewer));
            if ($viewer !== null && str_starts_with($for, 'group:')) {
                $groups ??= GroupMember::query()->where('user_id', $viewer->id)->where('state', 'active')->pluck('group_id')->map(fn ($id): int => (int) $id)->all();
                $shows = in_array((int) substr($for, 6), $groups, true);
            }
            if ($shows) {
                $menu[] = [$name, $slug];
            }
        }

        return $menu;
    }

    /** "Members" means members here too: their address is confirmed and they've been let in. Whoever builds the pages reads them. */
    public static function member(?User $viewer): bool
    {
        return $viewer !== null && ($viewer->hasArrived() || $viewer->can('pages.manage'));
    }

    public function mayOpen(Page $page, ?User $viewer): bool
    {
        return match ($page->audience) {
            'members' => self::member($viewer),
            'group' => $viewer !== null && $page->group_id !== null
                && (GroupMember::query()->where('group_id', $page->group_id)->where('user_id', $viewer->id)->where('state', 'active')->exists() || $viewer->can('pages.manage')),
            default => true,
        };
    }

    /**
     * @param  list<array<string, mixed>>  $blocks
     * @param  array<string, mixed>|null  $look
     */
    public function create(User $by, string $kind, string $title, array $blocks, ?array $look = null, ?string $slug = null): Page
    {
        if ($kind === Page::HOME && ($home = Page::query()->where('kind', Page::HOME)->first()) !== null) {
            return $home;
        }
        $page = new Page(['kind' => $kind, 'title' => $title, 'slug' => $kind === Page::HOME ? null : $this->freeSlug($slug ?? $title), 'created_by' => $by->id, 'updated_by' => $by->id]);
        $page->blocks = $this->clean($blocks, [], null);
        $page->look = Look::clean($look);
        $page->pictures = Pictures::idsIn([$page->blocks]);
        $page->save();

        return $page;
    }

    /**
     * The addresses that lead to a block: its own, and the ones it had before.
     *
     * @param  array<string, mixed>  $block
     * @return list<string>
     */
    public static function parts(array $block): array
    {
        return isset($block['part']) ? [$block['part'], ...($block['also'] ?? [])] : [];
    }

    /**
     * Blocks as they may be stored: known kinds, their own fields and nothing else. A block this person may not change
     * (a Pro one without Pro, someone's own HTML, one whose extension is off) keeps what it had: it can still be moved,
     * hidden or deleted.
     *
     * @param  array<mixed>  $in
     * @param  list<array<string, mixed>>  $before
     * @param  User|null  $by  null: core itself (a starting page)
     * @return list<array<string, mixed>>
     */
    public function clean(array $in, array $before, ?User $by): array
    {
        $had = array_column($before, null, 'id');
        $pro = $by === null || $this->pro->has(self::PRO);
        $out = [];
        foreach (array_slice(array_values(array_filter($in, 'is_array')), 0, self::MAX_BLOCKS) as $b) {
            $id = is_string($b['id'] ?? null) && preg_match('/^[a-z0-9]{4,12}$/', $b['id']) ? $b['id'] : Str::lower(Str::random(8));
            if (isset($out[$id])) {
                $id = Str::lower(Str::random(8));
            }
            $was = $had[$id] ?? null;
            $type = $this->registry->get(is_string($b['type'] ?? null) ? $b['type'] : '');
            if ($type === null || ($by !== null && ! $this->mayChange($type, $by))) {
                if ($was !== null && $was['type'] === ($b['type'] ?? null)) {
                    $out[$id] = ['hidden' => ! empty($b['hidden'])] + $was;
                }

                continue;
            }
            $layouts = $type->layouts();
            $new = [
                'id' => $id, 'type' => $type->type(),
                'layout' => is_string($b['layout'] ?? null) && isset($layouts[$b['layout']]) ? $b['layout'] : (string) (array_key_first($layouts) ?? ''),
                'tone' => $type->hasTone() && in_array($b['tone'] ?? null, ['soft', 'accent', 'dark'], true) ? $b['tone'] : 'page',
                'hidden' => ! empty($b['hidden']),
                'c' => Field::cleanAll($type->fields(), is_array($b['c'] ?? null) ? $b['c'] : []),
            ];
            // The Design tab and "Who sees it" are Pro: without it they stay as they were.
            $extra = $pro ? ['design' => Design::clean($b['design'] ?? null), 'who' => self::who($b['who'] ?? null)] : ['design' => $was['design'] ?? null, 'who' => $was['who'] ?? null];
            $above = Field::text('above', '', 60)->clean($b['above'] ?? null);
            // An address for this part of the page (#groups). Two can't have the same, and some are the site's own.
            $part = Link::part($b['part'] ?? null);
            // The names it had before still lead here ("also").
            $taken = array_merge([], ...array_map(self::parts(...), array_values($out)));
            $names = [];
            foreach ([$part, ...array_slice(array_filter((array) ($b['also'] ?? []), is_string(...)), 0, 5)] as $name) {
                $name = Link::part($name);
                if ($name !== '' && preg_match('/^(main$|b-|fw-)/', $name) !== 1 && ! in_array($name, [...$names, ...$taken], true)) {
                    $names[] = $name;
                }
            }
            $out[$id] = $new + array_filter($extra) + array_filter(['above' => $above, 'part' => $names[0] ?? '', 'also' => array_slice($names, 1)], fn (string|array $v): bool => $v !== '' && $v !== []);
        }

        // A button to a part that's gone leads nowhere, so it isn't drawn.
        foreach ($out as $id => $b) {
            $c = (array) $b['c'];
            array_walk_recursive($c, function (mixed &$v, int|string $k) use ($out): void {
                $v = $k === 'to' && is_string($v) && str_starts_with($v, '#b-') && ! isset($out[substr($v, 3)]) ? '' : $v;
            });
            $out[$id] = ['c' => $c] + $b;
        }

        return array_values($out);
    }

    public function mayChange(Block $type, User $by): bool
    {
        return ($type->feature() === null || $this->pro->has($type->feature())) && ($type->permission() === null || $by->can($type->permission()));
    }

    /**
     * @param  array{blocks: array<mixed>, look?: mixed}  $draft
     * @return int|null the new revision, or null when someone else saved or took over since
     */
    public function save(Page $page, User $by, string $key, int $rev, array $draft): ?int
    {
        $blocks = $this->clean($draft['blocks'], $page->blocks, $by);
        $look = $this->pro->has(self::PRO) ? Look::clean($draft['look'] ?? null) : $page->look;
        $saved = Page::query()->whereKey($page->id)->where('rev', $rev)->where('editing_key', $key)->toBase()->update([
            'blocks' => self::json($blocks), 'look' => $look === null ? null : self::json($look), 'rev' => $rev + 1, 'updated_by' => $by->id,
            'pictures' => self::json(Pictures::idsIn([$blocks, $page->live])), 'editing_at' => now(), 'updated_at' => now(),
        ]);

        return $saved === 1 ? $rev + 1 : null;
    }

    /** Start editing: yours if nobody else is, or if you take it over. Returns whether it's yours. */
    public function edit(Page $page, User $by, string $key, bool $takeOver = false): bool
    {
        $q = Page::query()->whereKey($page->id);
        if (! $takeOver) {
            $q->where(fn ($q) => $q->whereNull('editing_key')->orWhere('editing_key', $key)->orWhereNull('editing_at')->orWhere('editing_at', '<', now()->subSeconds(self::EDITING_SECONDS)));
        }

        // Counted by the key, not by changed rows: MariaDB counts a row set to what it was as unchanged.
        $q->toBase()->update(['editing_by' => $by->id, 'editing_key' => $key, 'editing_at' => now()]);

        return Page::query()->whereKey($page->id)->value('editing_key') === $key;
    }

    /**
     * What the draft says goes live, with its name in the menu, its words for search, who may open it and when.
     *
     * @param  array<string, mixed>  $with
     */
    public function publish(Page $page, User $by, array $with = []): Page
    {
        $this->guard($page, $by);
        $pro = $this->pro->has(self::PRO);
        // A date is never quietly dropped: without it the page would be up now, not next week.
        if (! $pro && (! $page->isHome() || filled($with['publish_at'] ?? null) || filled($with['unpublish_at'] ?? null))) {
            throw ValidationException::withMessages(['page' => __('forumwright::pages.needs_pro')]);
        }
        $chosen = $with === [] ? [] : $this->chosen($page, $with, $pro);
        $at = $pro ? $this->later($with['publish_at'] ?? null, 'publish_at') : null;
        if (($down = $chosen['unpublish_at'] ?? null) !== null && $at?->gte(Carbon::parse($down))) {
            throw ValidationException::withMessages(['unpublish_at' => __('forumwright::pages.down_before_up')]);
        }
        $page->updated_by = $by->id;
        // Whoever publishes without a word about the menu leaves it as it is.
        $intoMenu = $page->isHome() || ! array_key_exists('menu_name', $with) ? null : $this->intoMenu($page, $chosen['menu_name'] !== null);
        if (($chosen['audience'] ?? 'everyone') !== 'everyone' && app(OwnAddress::class)->of($page->id) !== null) {
            throw ValidationException::withMessages(['audience' => __('forumwright::pages.own_everyone')]);
        }
        if ($at !== null) {
            if ($intoMenu === true && ! $page->isLive()) {
                $this->tellMenu($page, true); // its place is kept from now on, and nobody sees it before the page is there
            } elseif ($intoMenu !== null) {
                $chosen['in_menu'] = $intoMenu;
            }
            // Not one column changes: who may open what's live now, and where, stays as it is until then.
            $page->forceFill(['publish_at' => $at, 'waiting' => $chosen])->save();
            $this->reindex();
            $this->log->record($by, 'page.scheduled', 'page', $page->id, ['title' => $chosen['title'], 'at' => $at->toIso8601String()]);

            return $page;
        }
        $page->waiting = $chosen === [] ? null : $chosen + ['in_menu' => $intoMenu];
        $this->goLive($page, $by);
        $this->log->record($by, 'page.published', 'page', $page->id, ['title' => $page->title]);

        return $page;
    }

    /** The front page of another address is only an owner's to publish or to take down. $by null: a date they set. */
    private function guard(Page $page, ?User $by): void
    {
        if ($by !== null && ($own = app(OwnAddress::class))->of($page->id) !== null && ! $own->may($by)) {
            throw ValidationException::withMessages(['page' => __('forumwright::pages.own_owner')]);
        }
    }

    /**
     * What the Publish window says, checked: the columns to set when it goes live.
     *
     * @param  array<string, mixed>  $with
     * @return array<string, mixed>
     */
    private function chosen(Page $page, array $with, bool $pro): array
    {
        $words = fn (string $k, int $max): ?string => is_scalar($with[$k] ?? null) && ($v = trim(mb_substr((string) $with[$k], 0, $max))) !== '' ? $v : null;
        $set = [
            'title' => $words('title', 120) ?? $page->title, 'search_title' => $words('search_title', 120), 'description' => $words('description', 200),
            'noindex' => ! empty($with['noindex']), 'menu_name' => $page->isHome() ? null : $words('menu_name', 40),
        ];
        if (! $page->isHome()) {
            $set['slug'] = $this->slug($words('slug', 200) ?? (isset($with['slug']) ? '' : (string) $page->slug), $page);
        }
        if (! $pro) {
            return $set;
        }
        $number = fn (string $k): int => is_numeric($with[$k] ?? null) ? (int) $with[$k] : 0;
        $audience = in_array($with['audience'] ?? null, self::AUDIENCES, true) ? $with['audience'] : 'everyone';
        if ($audience === 'group' && ! Group::query()->whereNull('course_id')->whereKey($number('group_id'))->exists()) {
            throw ValidationException::withMessages(['group_id' => __('forumwright::pages.pick_group')]);
        }

        $shared = PagePicture::query()->whereKey($number('share_picture'))->exists() ? $number('share_picture') : null; // gone: the page's own first one

        return $set + [
            'share_picture' => $shared, 'share_alt' => $shared === null ? null : $words('share_alt', 200),
            'audience' => $audience, 'group_id' => $audience === 'group' ? $number('group_id') : null,
            'unpublish_at' => $this->later($with['unpublish_at'] ?? null, 'unpublish_at')?->toIso8601String(),
        ];
    }

    /** The set date is off, and nothing chosen for it stays. The draft does. */
    public function unschedule(Page $page, User $by): void
    {
        $this->guard($page, $by);
        $page->forceFill(['publish_at' => null, 'waiting' => null, 'updated_by' => $by->id])->save();
        $this->reindex();
        $this->log->record($by, 'page.unscheduled', 'page', $page->id, ['title' => $page->title]);
    }

    /** @param User|null $by null: its set time came */
    private function goLive(Page $page, ?User $by): void
    {
        $intoMenu = $page->waiting['in_menu'] ?? null;
        $this->db->transaction(function () use ($page, $by): void {
            if ($page->waiting !== null) {
                $set = $page->waiting;
                if (isset($set['group_id']) && ! Group::query()->whereKey($set['group_id'])->exists()) {
                    $set['group_id'] = null; // deleted since: still for a group, so nobody new gets in
                }
                if (isset($set['unpublish_at'])) {
                    $set['unpublish_at'] = Carbon::parse($set['unpublish_at'])->setTimezone(config('app.timezone'));
                }
                unset($set['in_menu']);
                $page->forceFill($set);
                $page->waiting = null;
            }
            $page->live = ['blocks' => $page->blocks, 'look' => $page->look];
            $page->drawn = $this->renderer->draw($page->live, $page->drawn['parts'] ?? []);
            $page->pictures = Pictures::idsIn([$page->blocks, ['pic' => $page->share_picture]]);
            $page->version++;
            $opens = $page->published_at === null;
            $page->published_at ??= now();
            $page->publish_at = null;
            $page->save();
            PageVersion::query()->create(['page_id' => $page->id, 'live' => $page->live, 'pictures' => $page->pictures, 'user_id' => $by?->id]);
            $keep = $this->pro->has(self::PRO) ? self::VERSIONS_PRO : self::VERSIONS;
            $last = PageVersion::query()->where('page_id', $page->id)->where('draft', false)->orderByDesc('id')->skip($keep - 1)->value('id');
            if ($last !== null) {
                PageVersion::query()->where('page_id', $page->id)->where('id', '<', $last)->delete();
            }
            // A new version of a home page that's up leaves the front page alone: somebody may have chosen another one since.
            if ($opens && $page->isHome() && $this->settings->get('site.home') !== 'page') {
                $this->settings->set('pages.before', $this->settings->get('site.home', 'discussions')); // what the front page goes back to
                $this->settings->set('site.home', 'page');
            }
        });
        $this->renderer->drew($page->id, $page->drawn['parts'] ?? []);
        $intoMenu === null || $this->tellMenu($page, $intoMenu); // before the menu hears of a new name: a group it opened keeps the one people know
        $this->reindex();
    }

    public function unpublish(Page $page, ?User $by): void
    {
        $this->guard($page, $by);
        // By itself, at its date: a new version that's set for later still comes. By hand: that's off too.
        $page->forceFill(($by === null ? [] : ['publish_at' => null, 'waiting' => null]) + ['published_at' => null, 'unpublish_at' => null, 'live' => null, 'drawn' => null, 'updated_by' => $by->id ?? $page->updated_by, 'pictures' => Pictures::idsIn([$page->blocks])])->save();
        $this->afterGone($page);
        $this->log->record($by, 'page.unpublished', 'page', $page->id, ['title' => $page->title]);
    }

    public function delete(Page $page, User $by): void
    {
        $this->guard($page, $by);
        app(OwnAddress::class)->forget($page->id);
        $page->delete(); // its versions with it; its pictures go with the daily sweep
        $this->afterGone($page);
        $this->log->record($by, 'page.deleted', 'page', $page->id, ['title' => $page->title]);
    }

    private function afterGone(Page $page): void
    {
        if ($page->isHome() && $this->settings->get('site.home') === 'page') {
            $this->settings->set('site.home', $this->settings->get('pages.before', 'discussions'));
        }
        $this->renderer->drew($page->id, []);
        $this->reindex();
    }

    /** In the menu under its own name, or not. */
    public function inMenu(Page $page, User $by, bool $on): void
    {
        $intoMenu = $this->intoMenu($page, $on);
        $page->update(['menu_name' => $on ? mb_substr($page->title, 0, 40) : null, 'updated_by' => $by->id]
            + ($page->waiting === null ? [] : ['waiting' => ['menu_name' => $on ? mb_substr((string) $page->chosen('title'), 0, 40) : null] + array_diff_key($page->waiting, ['in_menu' => 1])]));
        $intoMenu === null || $this->tellMenu($page, $intoMenu);
        $this->reindex();
    }

    /** Where a page is in the header's menu: null when it isn't, '' on top, or the name of the group it's in. */
    public function whereInMenu(Page $page, ?User $for = null): ?string
    {
        $menus = app(Menus::class);
        if ($menus->own('header') !== null) {
            return $menus->where('page:'.$page->id, $for);
        }

        return ($page->isLive() ? $page->menu_name : $page->chosen('menu_name')) === null ? null : '';
    }

    /** Into the menu, out of it, or null when that's how it is already. The owner's own arranging is never undone by a page that only gets published again. */
    private function intoMenu(Page $page, bool $on): ?bool
    {
        if (app(Menus::class)->own('header') === null && ! app(Drafts::class)->isOpen()) {
            return null; // nobody arranged one, and nobody is trying to
        }

        return $on === ($this->whereInMenu($page) !== null) ? null : $on;
    }

    /** A menu the owner arranged has the page as one of its links. Without one, the site shows the pages that have a name for the menu. */
    private function tellMenu(Page $page, bool $on): void
    {
        $on ? app(Drafts::class)->put('page:'.$page->id) : app(Drafts::class)->take('page:'.$page->id);
    }

    /**
     * A version comes back as the draft: nothing changes for visitors until it's published. The draft it replaces is
     * kept among the versions.
     *
     * @return int|null the new revision, or null when someone else saved or took over since
     */
    public function restore(Page $page, PageVersion $version, User $by, string $key, int $rev): ?int
    {
        if ($page->rev !== $rev) {
            return null;
        }

        return $this->db->transaction(function () use ($page, $version, $by, $key, $rev): ?int {
            $look = $version->live['look'] ?? null;
            $done = Page::query()->whereKey($page->id)->where('rev', $rev)->where('editing_key', $key)->toBase()->update([
                'blocks' => self::json($version->live['blocks']), 'look' => $look === null ? null : self::json($look), 'rev' => $rev + 1, 'updated_by' => $by->id,
                'pictures' => self::json(Pictures::idsIn([$version->live['blocks'], $page->live])), 'editing_at' => now(), 'updated_at' => now(),
            ]);
            if ($done !== 1) {
                return null;
            }
            $draft = ['blocks' => $page->blocks, 'look' => $page->look];
            if ($draft !== $page->live && $draft !== $version->live) {
                PageVersion::query()->create(['page_id' => $page->id, 'live' => $draft, 'pictures' => Pictures::idsIn($draft['blocks']), 'draft' => true, 'user_id' => $page->updated_by]);
                $last = PageVersion::query()->where('page_id', $page->id)->where('draft', true)->orderByDesc('id')->skip(self::DRAFTS)->value('id');
                if ($last !== null) {
                    PageVersion::query()->where('page_id', $page->id)->where('draft', true)->where('id', '<=', $last)->delete();
                }
            }
            $page->refresh();

            return $rev + 1;
        });
    }

    /** The link to a draft for someone without an account: good for a week, or until it's turned off. */
    public function previewLink(Page $page): string
    {
        if ($page->preview_key === null) {
            $page->forceFill(['preview_key' => Str::random(20)])->save();
        }

        return URL::temporarySignedRoute('forumwright.pages.preview', now()->addDays(7), ['page' => $page->id, 'k' => $page->preview_key]);
    }

    /** Every preview link given out so far stops working. */
    public function endPreviews(Page $page, User $by): void
    {
        $page->forceFill(['preview_key' => null])->save();
        $this->log->record($by, 'page.previews_ended', 'page', $page->id, ['title' => $page->title]);
    }

    /** Whether a page shows only this tag's discussions somewhere: a block keeps the number in its JSON, so no foreign key says so. */
    public function usesTag(int $tag): bool
    {
        return Page::query()->where(function ($q) use ($tag): void {
            foreach (['blocks', 'live'] as $column) {
                $q->orWhere($column, 'like', '%"tag":'.$tag.',%')->orWhere($column, 'like', '%"tag":'.$tag.'}%');
            }
        })->exists();
    }

    /** Whether a page's time came. One look at the settings, so the minute costs nothing on a site without dates. */
    public function waits(): bool
    {
        $next = $this->index()['next'];

        return $next !== null && $next <= now()->getTimestamp();
    }

    /** Pages whose time came: up or down. */
    public function tick(): void
    {
        if (! $this->waits()) {
            return;
        }
        foreach (Page::query()->whereNotNull('publish_at')->where('publish_at', '<=', now())->limit(20)->get() as $page) {
            try {
                $this->goLive($page, null);
                $this->log->record(null, 'page.published', 'page', $page->id, ['title' => $page->title, 'set' => true]);
            } catch (\Throwable $e) {
                report($e); // tried again in a minute; the other pages don't wait for it
            }
        }
        foreach (Page::query()->whereNotNull('unpublish_at')->where('unpublish_at', '<=', now())->limit(20)->get() as $page) {
            $this->unpublish($page, null);
        }
        $this->reindex();
    }

    /** Writes down which pages are live, where, and what's in the menu. */
    public function reindex(): void
    {
        $map = $menu = [];
        $home = $next = null;
        foreach (Page::query()->orderBy('id')->get(['id', 'kind', 'slug', 'menu_name', 'title', 'published_at', 'publish_at', 'unpublish_at', 'audience', 'group_id']) as $p) {
            foreach ([$p->publish_at, $p->unpublish_at] as $at) {
                $next = $at === null ? $next : min($next ?? PHP_INT_MAX, $at->getTimestamp());
            }
            if (! $p->isLive()) {
                continue;
            }
            if ($p->isHome()) {
                $home = $p->id;
            } elseif ($p->slug !== null) {
                $map[$p->slug] = $p->id;
                if ($p->menu_name !== null) {
                    $menu[] = [$p->menu_name, $p->slug, $p->audience === 'group' ? 'group:'.$p->group_id : $p->audience];
                }
            }
        }
        $was = $this->index();
        $old = array_filter($was['map'] + $was['old'], fn (int $id, string $slug): bool => in_array($id, $map, true) && ! isset($map[$slug]), ARRAY_FILTER_USE_BOTH);
        $index = ['map' => $map, 'old' => $old, 'menu' => $menu, 'home' => $home, 'next' => $next];
        if (array_filter($index) === []) {
            $this->settings->forget(self::INDEX);
        } elseif ($index != $was) {
            $this->settings->set(self::INDEX, $index);
        }
        app(Menus::class)->refresh('page');
    }

    /** From here on this request is a signed-out visitor's: what a preview shows is what visitors get, header and all. */
    public static function asVisitor(): void
    {
        config(['auth.guards.nobody' => ['driver' => 'nobody']]);
        Auth::viaRequest('nobody', fn () => null);
        Auth::shouldUse('nobody');
    }

    /** Whether nothing else on the site answers here: a page never hides a part of the site. */
    public function taken(string $slug, ?int $except = null): bool
    {
        $first = array_map(fn ($r): string => explode('/', ltrim($r->uri(), '/'))[0], Route::getRoutes()->getRoutes());

        return in_array($slug, $first, true) || in_array($slug, ['up', 'build', 'storage', 'vendor', 'brand', 'admin', 'api', 'install', 'pages'], true)
            || file_exists(public_path($slug)) || in_array($slug, array_column(Page::query()->whereNotNull('waiting')->when($except !== null, fn ($q) => $q->where('id', '<>', $except))->get(['waiting'])->pluck('waiting')->all(), 'slug'), true)
            || Page::query()->where('slug', $slug)->when($except !== null, fn ($q) => $q->where('id', '<>', $except))->exists();
    }

    /** Who else on the site answers at this address by now, usually an extension that came later: they win, and nobody sees the page. */
    public function addressOf(string $slug): ?string
    {
        $ask = Request::create('/'.$slug);
        foreach ($this->answering() as $route) {
            $first = explode('/', $route->uri())[0];
            if (($first === $slug || str_starts_with($first, '{')) && $route->matches($ask)) {
                return (string) ($route->getAction('extension') ?? 'Forumwright');
            }
        }

        return null;
    }

    /** @return list<\Illuminate\Routing\Route> everything that answers before a built page does */
    private function answering(): array
    {
        return $this->answering ??= array_values(array_filter(Route::getRoutes()->getRoutesByMethod()['GET'] ?? [], fn ($r): bool => ! $r->isFallback));
    }

    private function slug(string $given, Page $page): string
    {
        $slug = Str::limit(Str::slug($given), 80, '');
        if ($slug === '') {
            throw ValidationException::withMessages(['slug' => __('forumwright::pages.slug_empty')]);
        }
        if (($slug !== $page->slug && $this->taken($slug, $page->id)) || $this->addressOf($slug) !== null) {
            throw ValidationException::withMessages(['slug' => __('forumwright::pages.slug_taken')]);
        }

        return $slug;
    }

    private function freeSlug(string $from): string
    {
        $base = Str::limit(Str::slug($from), 70, '') ?: 'page';
        for ($slug = $base, $n = 2; $this->taken($slug); $n++) {
            $slug = $base.'-'.$n;
        }

        return $slug;
    }

    private function later(mixed $v, string $field): ?Carbon
    {
        $at = Field::moment($field, '')->clean($v);
        if (! is_string($at)) {
            return blank($v) ? null : throw ValidationException::withMessages([$field => __('forumwright::pages.pick_time')]);
        }
        $at = Carbon::parse($at);
        if ($at->isPast()) {
            throw ValidationException::withMessages([$field => __('forumwright::pages.time_past')]);
        }

        return $at->setTimezone(config('app.timezone'));
    }

    private static function who(mixed $v): ?string
    {
        return is_string($v) && preg_match('/^(guests|members|group:\d{1,18})$/', $v) ? $v : null;
    }

    private static function json(mixed $v): string
    {
        return json_encode($v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
