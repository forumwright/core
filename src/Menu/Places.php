<?php

namespace Forumwright\Menu;

use Forumwright\Courses\Courses;
use Forumwright\Http\Controllers\HomeController;
use Forumwright\Knowledge\Articles;
use Forumwright\Knowledge\Sections;
use Forumwright\Models\User;
use Forumwright\Pages\Pages;
use Forumwright\Settings\Settings;
use Forumwright\Support\HeaderNav;

/** The site's own places a menu can lead to, by name. Nothing here asks the database. */
final class Places
{
    /** The last three are on the product's website, for a site that has one (FW_SITE_URL). */
    public const ALL = ['home', 'discussions', 'groups', 'courses', 'kb', 'search', 'privacy', 'features', 'roadmap', 'founding'];

    public const ON_WEBSITE = ['features', 'roadmap', 'founding'];

    /** What each looks like in a list, until the owner picks another. */
    public const ICONS = ['home' => 'home', 'discussions' => 'chat', 'groups' => 'users', 'courses' => 'cap', 'kb' => 'handbook', 'search' => 'search', 'privacy' => 'lock', 'features' => 'globe', 'roadmap' => 'globe', 'founding' => 'globe'];

    /** @return array{label: string, url: string, active: bool, icon: string, about: string}|null null: there's nothing there for them (no course yet, nothing to read) */
    public static function find(string $name, ?User $me): ?array
    {
        $req = request();
        $site = rtrim((string) config('forumwright.site_url'), '/');
        [$url, $active] = match ($name) {
            'home' => [route('forumwright.home'), $req->routeIs('forumwright.home')],
            'discussions' => [route('forumwright.discussions'), $req->routeIs('forumwright.discussions*') || $req->routeIs('forumwright.tags*') || ($req->routeIs('forumwright.home') && self::frontIsForum($me))],
            'groups' => [route('forumwright.groups'), $req->routeIs('forumwright.groups*') || $req->routeIs('forumwright.posts*')],
            // Once the site has a published one (or a closed one that students still have), or for whoever may make the first.
            'courses' => HeaderNav::hasCourses() || ($me !== null && app(Settings::class)->get('courses.any_closed', false)) || ($me !== null && app(Courses::class)->canCreate($me))
                ? [route('forumwright.courses'), $req->routeIs('forumwright.courses*')] : [null, false],
            // Once it has something to read, or for whoever may write the first article.
            'kb' => app(Sections::class)->shown($me) || ($me !== null && app(Articles::class)->canWrite($me)) ? [route('forumwright.kb'), $req->routeIs('forumwright.kb*')] : [null, false],
            'search' => [route('forumwright.search'), $req->routeIs('forumwright.search')],
            'privacy' => [route('forumwright.privacy'), $req->routeIs('forumwright.privacy')],
            'features' => [$site === '' ? null : $site.'/#features', false],
            'roadmap' => [$site === '' ? null : $site.'/roadmap', false],
            'founding' => [$site === '' ? null : $site.'/#preorder', false],
            default => [null, false],
        };

        return $url === null ? null : ['label' => self::label($name), 'url' => $url, 'active' => $active, 'icon' => self::ICONS[$name], 'about' => self::about($name)];
    }

    /** In the reader's language, until the owner writes a name of their own. */
    public static function label(string $name): string
    {
        return match ($name) {
            'home' => __('forumwright::ui.menu_home'),
            'discussions' => __('forumwright::discussions.discussions'),
            'groups' => __('forumwright::groups.groups'),
            'courses' => __('forumwright::courses.courses'),
            'kb' => HeaderNav::knowledgeName(),
            'search' => __('forumwright::search.title'),
            'privacy' => __('forumwright::legal.privacy'),
            'features', 'roadmap', 'founding' => __('forumwright::ui.nav_'.$name),
            default => '',
        };
    }

    /** One line about it, for a wide panel. */
    public static function about(string $name): string
    {
        return in_array($name, ['home', 'discussions', 'groups', 'courses', 'kb', 'search', 'privacy'], true) ? __('forumwright::ui.menu_about_'.$name) : '';
    }

    /** What the place itself is called as the first line of its own group. */
    public static function first(string $name): string
    {
        return in_array($name, ['discussions', 'groups', 'courses', 'kb'], true) ? __('forumwright::ui.menu_all_'.$name) : self::label($name);
    }

    private static function frontIsForum(?User $me): bool
    {
        $front = HomeController::front(app(Settings::class));

        return $front === 'discussions' || ($front === 'page' && app(Pages::class)->front($me) === null);
    }
}
