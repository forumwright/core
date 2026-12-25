<?php

namespace Forumwright\Admin;

use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/** The admin: core's pages come from ForumwrightPlugin; admins must use an authenticator app. */
class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login(SignIn::class)
            ->brandName('Forumwright')
            ->brandLogo(asset('brand/logo.svg'))
            ->darkModeBrandLogo(asset('brand/logo-dark.svg'))
            ->brandLogoHeight('1.75rem')
            ->favicon(asset('brand/favicon.svg'))
            ->multiFactorAuthentication([AppAuthentication::make()->recoverable()], isRequired: true)
            ->plugin(ForumwrightPlugin::make())
            ->pages([Dashboard::class])
            ->globalSearch(Search::class)
            ->globalSearchKeyBindings(['command+k', 'ctrl+k'])
            ->middleware([
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([Authenticate::class]);
    }
}
