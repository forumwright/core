<?php

namespace Forumwright\Admin;

use Filament\Contracts\Plugin;
use Filament\Forms\Components\BaseFileUpload;
use Filament\Panel;
use Filament\Support\Facades\FilamentView;
use Filament\Support\View\Components\ButtonComponent;
use Filament\Support\View\Components\ToggleComponent;
use Filament\View\PanelsRenderHook;
use Forumwright\Admin\Pages\AccessChecker;
use Forumwright\Admin\Pages\Appearance;
use Forumwright\Admin\Pages\CoursesAdmin;
use Forumwright\Admin\Pages\DossierSettings;
use Forumwright\Admin\Pages\Email;
use Forumwright\Admin\Pages\Extensions;
use Forumwright\Admin\Pages\Federation;
use Forumwright\Admin\Pages\Import;
use Forumwright\Admin\Pages\ProLicense;
use Forumwright\Admin\Pages\Roles;
use Forumwright\Admin\Pages\SiteSettings;
use Forumwright\Admin\Pages\Updates;
use Forumwright\Admin\Pages\WhoDidWhat;
use Forumwright\Admin\Resources\Connections\ConnectionsResource;
use Forumwright\Admin\Resources\Members\MembersResource;
use Forumwright\Admin\Resources\Prefixes\PrefixesResource;
use Forumwright\Admin\Resources\Reports\ReportsResource;
use Forumwright\Admin\Resources\Tags\TagsResource;
use Forumwright\Admin\Widgets\CommunityStats;
use Forumwright\Admin\Widgets\ForumwrightNews;
use Forumwright\Admin\Widgets\HotDiscussions;
use Forumwright\Admin\Widgets\NewestMembers;
use Forumwright\Admin\Widgets\OnlineNow;
use Forumwright\Admin\Widgets\ProBanner;
use Forumwright\Admin\Widgets\SiteOverview;
use Forumwright\Door\Door;
use Forumwright\Settings\Theme;

/** Core's admin pages, plus whatever extensions added through Extend\Admin. */
final class ForumwrightPlugin implements Plugin
{
    public static function make(): self
    {
        return new self;
    }

    public function getId(): string
    {
        return 'forumwright';
    }

    public function register(Panel $panel): void
    {
        // An upload field takes new files and the one already saved, never a path the browser names: with one, an admin
        // could read any private file (a backup). For every field in the panel, extensions' too.
        BaseFileUpload::configureUsing(fn (BaseFileUpload $f) => $f->preventFilePathTampering());
        app()->bind(ButtonComponent::class, MainButton::class);
        app()->bind(ToggleComponent::class, MainToggle::class);
        $registry = app(AdminRegistry::class);
        $panel
            ->colors(fn (): array => ['primary' => app(Theme::class)->shades()]) // the site's own accent
            ->resources([MembersResource::class, ReportsResource::class, TagsResource::class, PrefixesResource::class, ConnectionsResource::class, ...$registry->resources])
            ->pages([Roles::class, WhoDidWhat::class, AccessChecker::class, Pages\WhoGetsIn::class, Pages\JoiningQuestions::class, SiteSettings::class, Appearance::class, Pages\MenuAdmin::class, Pages\PagesAdmin::class, Email::class, Pages\NetworksAdmin::class, Federation::class, ProLicense::class, Import::class, Updates::class, Pages\BackupsAdmin::class, DossierSettings::class, CoursesAdmin::class, Pages\KnowledgeAdmin::class, Pages\HelperAdmin::class, Pages\ReactionsAdmin::class, Extensions::class, ...$registry->pages])
            ->widgets([Widgets\ImportCheck::class, Widgets\GroupsWithoutOwner::class, Widgets\StuckGroups::class, ProBanner::class, CommunityStats::class, OnlineNow::class, NewestMembers::class, HotDiscussions::class, ForumwrightNews::class, SiteOverview::class, ...$registry->widgets]);
    }

    public function boot(Panel $panel): void
    {
        // Core admin pages' styles, once per page (Filament 5 ships no utility classes).
        FilamentView::registerRenderHook(
            PanelsRenderHook::HEAD_END,
            fn (): string => view('forumwright::admin.styles')->render(),
        );
        // On an extension's page: the way back to Extensions, and its other pages.
        FilamentView::registerRenderHook(PanelsRenderHook::CONTENT_START, function (array $scopes): string {
            $of = array_values(array_intersect_key(app(AdminRegistry::class)->extensions, array_flip($scopes)))[0] ?? null;

            return $of !== null && Extensions::canAccess() ? view('forumwright::admin.extension-way', ['id' => $of, 'here' => $scopes])->render() : '';
        });
        // Before the opening day nobody forgets that it's closed, in the admin either. The page about it says so itself.
        FilamentView::registerRenderHook(
            PanelsRenderHook::CONTENT_START,
            fn (): string => app(Door::class)->waiting() && auth()->check() && ! request()->routeIs(Pages\WhoGetsIn::getRouteName()) ? view('forumwright::door.band', ['round' => true])->render() : '',
        );
    }
}
