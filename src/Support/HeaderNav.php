<?php

namespace Forumwright\Support;

use Forumwright\Courses\Courses;
use Forumwright\Http\Controllers\HomeController;
use Forumwright\Knowledge\Articles;
use Forumwright\Knowledge\Sections;
use Forumwright\Models\Course;
use Forumwright\Models\User;
use Forumwright\Pages\Pages;
use Forumwright\Settings\Settings;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * The header's links. A site with a product website (FW_SITE_URL, like community.forumwright.com) shows the
 * same links as that website, so the two read as one place; any other install shows only its own.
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

    /** @return list<array{label: string, url: string, active: bool, icon: string|null}> */
    private static function added(?User $me): array
    {
        $out = [];
        /** @var array{label: string, route: string, when: (\Closure(?User): bool)|null, icon: string|null, owner: string} $link */
        foreach (app()->bound(self::ADDED) ? (array) app(self::ADDED) : [] as $link) {
            try {
                if (! Route::has($link['route']) || ($link['when'] !== null && ! ($link['when'])($me))) {
                    continue;
                }
                $label = trim((string) __($link['label']));
                $out[] = ['label' => $label, 'url' => route($link['route']), 'active' => request()->routeIs($link['route'], str_contains($link['route'], '.') ? Str::beforeLast($link['route'], '.').'.*' : $link['route']), 'icon' => $link['icon']];
            } catch (Throwable $e) {
                report(new RuntimeException("The menu link of {$link['owner']} failed: ".$e->getMessage(), previous: $e));
            }
        }

        return $out;
    }

    /**
     * The forum's own places, as somebody who isn't signed in sees them. Only settings are read, and nothing of an extension
     * runs, so an error page can show them.
     *
     * @return list<array{0: string, 1: string}>
     */
    public static function forStrangers(): array
    {
        $links = [[__('forumwright::discussions.discussions'), route('forumwright.discussions')], [__('forumwright::groups.groups'), route('forumwright.groups')]];
        if (self::hasCourses()) {
            $links[] = [__('forumwright::courses.courses'), route('forumwright.courses')];
        }
        if (app(Sections::class)->shown(null)) {
            $links[] = [self::knowledgeName(), route('forumwright.kb')];
        }

        return [...$links, ...array_map(fn (array $page): array => [$page[0], url('/'.$page[1])], app(Pages::class)->menu(null))];
    }

    /** @return list<array{label: string, url: string, active: bool, icon: string|null, more?: bool}> icon: in the Menu on phones; more: under "More", there's no room in the row */
    public static function items(): array
    {
        $req = request();
        $me = auth()->user();
        $me = $me instanceof User ? $me : null;
        $front = HomeController::front(app(Settings::class));
        $frontIsForum = $front === 'discussions' || ($front === 'page' && app(Pages::class)->front($me) === null);
        $onFront = $req->routeIs('forumwright.home');
        $inForum = $req->routeIs('forumwright.discussions*') || $req->routeIs('forumwright.tags*') || ($onFront && $frontIsForum);
        $inGroups = $req->routeIs('forumwright.groups*') || $req->routeIs('forumwright.posts*');
        $forum = [
            ['label' => __('forumwright::discussions.discussions'), 'url' => route('forumwright.discussions'), 'active' => $inForum, 'icon' => 'chat'],
            ['label' => __('forumwright::groups.groups'), 'url' => route('forumwright.groups'), 'active' => $inGroups, 'icon' => 'users'],
        ];
        // Courses: once the site has a published one (or a closed one that students still have), or for whoever may make the first.
        if (self::hasCourses() || ($me instanceof User && app(Settings::class)->get('courses.any_closed', false)) || ($me instanceof User && app(Courses::class)->canCreate($me))) {
            $forum[] = ['label' => __('forumwright::courses.courses'), 'url' => route('forumwright.courses'), 'active' => $req->routeIs('forumwright.courses*'), 'icon' => 'cap'];
        }
        // The knowledge base: once it has something to read, or for whoever may write the first article.
        if (app(Sections::class)->shown($me instanceof User ? $me : null) || ($me instanceof User && app(Articles::class)->canWrite($me))) {
            $forum[] = ['label' => self::knowledgeName(), 'url' => route('forumwright.kb'), 'active' => $req->routeIs('forumwright.kb*'), 'icon' => 'handbook'];
        }
        // Built pages in the menu, each only for who may open it.
        foreach (app(Pages::class)->menu($me) as [$name, $slug]) {
            $forum[] = ['label' => $name, 'url' => url('/'.$slug), 'active' => $req->is($slug), 'icon' => 'page'];
        }
        $added = self::added($me instanceof User ? $me : null);
        $site = rtrim((string) config('forumwright.site_url'), '/');
        if ($site === '') {
            return [...$forum, ...self::fit($added, self::ROOM - count($forum))];
        }

        return [
            ['label' => __('forumwright::ui.nav_features'), 'url' => $site.'/#features', 'active' => false, 'icon' => 'globe'],
            ...$forum,
            ...self::fit($added, self::ROOM - count($forum) - 3),
            ['label' => __('forumwright::ui.nav_roadmap'), 'url' => $site.'/roadmap', 'active' => false, 'icon' => 'globe'],
            ['label' => __('forumwright::ui.nav_founding'), 'url' => $site.'/#preorder', 'active' => false, 'icon' => 'globe'],
        ];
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
