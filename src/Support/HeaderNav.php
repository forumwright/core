<?php

namespace Forumwright\Support;

use Forumwright\Courses\Courses;
use Forumwright\Http\Controllers\HomeController;
use Forumwright\Knowledge\Articles;
use Forumwright\Knowledge\Sections;
use Forumwright\Models\Course;
use Forumwright\Models\User;
use Forumwright\Settings\Settings;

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

    /** @return list<array{label: string, url: string, active: bool}> */
    public static function items(): array
    {
        $req = request();
        $frontIsForum = HomeController::front(app(Settings::class)) === 'discussions';
        $onFront = $req->routeIs('forumwright.home');
        $inForum = $req->routeIs('forumwright.discussions*') || $req->routeIs('forumwright.tags*') || ($onFront && $frontIsForum);
        $inGroups = $req->routeIs('forumwright.groups*') || $req->routeIs('forumwright.posts*');
        $forum = [
            ['label' => __('forumwright::discussions.discussions'), 'url' => route('forumwright.discussions'), 'active' => $inForum],
            ['label' => __('forumwright::groups.groups'), 'url' => route('forumwright.groups'), 'active' => $inGroups],
        ];
        // Courses: once the site has a published one (or a closed one that students still have), or for whoever may make the first.
        $me = auth()->user();
        if (self::hasCourses() || ($me instanceof User && app(Settings::class)->get('courses.any_closed', false)) || ($me instanceof User && app(Courses::class)->canCreate($me))) {
            $forum[] = ['label' => __('forumwright::courses.courses'), 'url' => route('forumwright.courses'), 'active' => $req->routeIs('forumwright.courses*')];
        }
        // The knowledge base: once it has something to read, or for whoever may write the first article.
        if (app(Sections::class)->shown($me instanceof User ? $me : null) || ($me instanceof User && app(Articles::class)->canWrite($me))) {
            $forum[] = ['label' => self::knowledgeName(), 'url' => route('forumwright.kb'), 'active' => $req->routeIs('forumwright.kb*')];
        }
        $site = rtrim((string) config('forumwright.site_url'), '/');
        if ($site === '') {
            return $forum;
        }

        return [
            ['label' => __('forumwright::ui.nav_features'), 'url' => $site.'/#features', 'active' => false],
            ...$forum,
            ['label' => __('forumwright::ui.nav_roadmap'), 'url' => $site.'/roadmap', 'active' => false],
            ['label' => __('forumwright::ui.nav_founding'), 'url' => $site.'/#preorder', 'active' => false],
            ['label' => __('forumwright::ui.nav_community'), 'url' => route('forumwright.home'), 'active' => $onFront && ! $frontIsForum],
        ];
    }
}
