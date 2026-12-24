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
 * same six links as that website, so the two read as one place; any other install shows its own two.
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

    /** @param array{label: string, route: string, when: (\Closure(?User): bool)|null, owner: string} $link from an extension */
    public static function add(array $link): void
    {
        app()->instance(self::ADDED, [...(app()->bound(self::ADDED) ? (array) app(self::ADDED) : []), $link]);
    }

    /** @return list<array{label: string, url: string, active: bool}> */
    private static function added(?User $me): array
    {
        $out = [];
        /** @var array{label: string, route: string, when: (\Closure(?User): bool)|null, owner: string} $link */
        foreach (app()->bound(self::ADDED) ? (array) app(self::ADDED) : [] as $link) {
            try {
                if (! Route::has($link['route']) || ($link['when'] !== null && ! ($link['when'])($me))) {
                    continue;
                }
                $label = trim((string) __($link['label']));
                $out[] = ['label' => $label, 'url' => route($link['route']), 'active' => request()->routeIs($link['route'], str_contains($link['route'], '.') ? Str::beforeLast($link['route'], '.').'.*' : $link['route'])];
            } catch (Throwable $e) {
                report(new RuntimeException("The menu link of {$link['owner']} failed: ".$e->getMessage(), previous: $e));
            }
        }

        return $out;
    }

    /** @return list<array{label: string, url: string, active: bool, more?: bool}> more: under "More", there's no room in the row */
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
            ['label' => __('forumwright::discussions.discussions'), 'url' => route('forumwright.discussions'), 'active' => $inForum],
            ['label' => __('forumwright::groups.groups'), 'url' => route('forumwright.groups'), 'active' => $inGroups],
        ];
        // Courses: once the site has a published one (or a closed one that students still have), or for whoever may make the first.
        if (self::hasCourses() || ($me instanceof User && app(Settings::class)->get('courses.any_closed', false)) || ($me instanceof User && app(Courses::class)->canCreate($me))) {
            $forum[] = ['label' => __('forumwright::courses.courses'), 'url' => route('forumwright.courses'), 'active' => $req->routeIs('forumwright.courses*')];
        }
        // The knowledge base: once it has something to read, or for whoever may write the first article.
        if (app(Sections::class)->shown($me instanceof User ? $me : null) || ($me instanceof User && app(Articles::class)->canWrite($me))) {
            $forum[] = ['label' => self::knowledgeName(), 'url' => route('forumwright.kb'), 'active' => $req->routeIs('forumwright.kb*')];
        }
        // Built pages in the menu, each only for who may open it.
        foreach (app(Pages::class)->menu($me) as [$name, $slug]) {
            $forum[] = ['label' => $name, 'url' => url('/'.$slug), 'active' => $req->is($slug)];
        }
        $added = self::added($me instanceof User ? $me : null);
        $site = rtrim((string) config('forumwright.site_url'), '/');
        if ($site === '') {
            return [...$forum, ...self::fit($added, self::ROOM - count($forum))];
        }

        return [
            ['label' => __('forumwright::ui.nav_features'), 'url' => $site.'/#features', 'active' => false],
            ...$forum,
            ...self::fit($added, self::ROOM - count($forum) - 4),
            ['label' => __('forumwright::ui.nav_roadmap'), 'url' => $site.'/roadmap', 'active' => false],
            ['label' => __('forumwright::ui.nav_founding'), 'url' => $site.'/#preorder', 'active' => false],
            ['label' => __('forumwright::ui.nav_community'), 'url' => route('forumwright.home'), 'active' => $onFront && ! $frontIsForum],
        ];
    }

    /**
     * @param  list<array{label: string, url: string, active: bool}>  $links
     * @return list<array{label: string, url: string, active: bool, more?: bool}>
     */
    private static function fit(array $links, int $room): array
    {
        $shown = count($links) <= $room ? count($links) : max(0, $room - 1); // "More" needs a place too

        return array_map(fn (array $link, int $i): array => $i < $shown ? $link : $link + ['more' => true], $links, array_keys($links));
    }
}
