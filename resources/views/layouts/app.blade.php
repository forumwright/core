@php
    $siteName = (string) app(\Forumwright\Settings\Settings::class)->get('site.name', config('app.name'));
    $locale = str_replace('_', '-', app()->getLocale());
    $rtl = in_array(strtok($locale, '-'), ['ar', 'he', 'fa', 'ur', 'ps', 'dv', 'yi'], true);
    $viewer = auth()->user();
    $outside = app(\Forumwright\Door\Door::class)->outside(); // one of the few pages a closed community still shows: no menu, no chat
    $homeScreen = app(\Forumwright\App\HomeScreen::class);
    $theme = app(\Forumwright\Settings\Theme::class);
    $themeValues = $theme->values();
    $unread = ! $outside && $viewer && $viewer->hasVerifiedEmail() ? app(\Forumwright\Messaging\Messenger::class)->unreadCount($viewer) : 0;
    $bell = ! $outside && $viewer && $viewer->hasVerifiedEmail() ? app(\Forumwright\Notifications\Notifier::class)->unreadCount($viewer) : 0;
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}" @if ($scheme = $pageScheme ?? $theme->forcedScheme()) data-theme="{{ $scheme }}" @endif data-fw-header="{{ $themeValues['header'] }}" @if ($theme->headerTone()) data-fw-header-tone="{{ $theme->headerTone() }}" @endif data-fw-corners="{{ $themeValues['corners'] }}" data-fw-font="{{ $themeValues['font'] }}" data-fw-ok="{{ __('forumwright::ui.dialog_ok') }}" data-fw-cancel="{{ __('forumwright::ui.dialog_cancel') }}" data-fw-sure="{{ __('forumwright::ui.dialog_sure') }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @php
        $pageTitle = isset($title) && $title !== '' ? $title.(empty($titleAsIs) ? ' · '.$siteName : '') : $siteName;
        $pageDescription = isset($description) && $description !== '' ? \Illuminate\Support\Str::limit(preg_replace('/\s+/u', ' ', empty($descriptionAsIs) ? strip_tags((string) $description) : (string) $description), empty($descriptionAsIs) ? 160 : 200) : null;
        // One address per page for search engines: what the page says it is, or this URL without its query.
        $pageCanonical = $canonical ?? url()->current();
    @endphp
    <title>{{ $pageTitle }}</title>
    <link rel="canonical" href="{{ $pageCanonical }}">
    @if ($pageDescription)<meta name="description" content="{{ $pageDescription }}">@endif
    @if (! empty($noindex) || ! config('forumwright.indexing'))<meta name="robots" content="noindex, nofollow">@endif
    <meta property="og:site_name" content="{{ $siteName }}">
    <meta property="og:title" content="{{ isset($title) && $title !== '' ? $title : $siteName }}">
    <meta property="og:url" content="{{ $pageCanonical }}">
    <meta property="og:type" content="{{ $ogType ?? 'website' }}">
    @if ($pageDescription)<meta property="og:description" content="{{ $pageDescription }}">@endif
    @php $shareImage = isset($ogImage) && is_string($ogImage) && $ogImage !== '' ? $ogImage : app(\Forumwright\Settings\ShareImage::class)->url(); @endphp
    <meta property="og:image" content="{{ $shareImage }}">
    @php $ogSize = $ogSize ?? (isset($ogImage) ? null : [\Forumwright\Settings\ShareImage::WIDTH, \Forumwright\Settings\ShareImage::HEIGHT]); @endphp
    @if ($ogSize)<meta property="og:image:width" content="{{ $ogSize[0] }}"><meta property="og:image:height" content="{{ $ogSize[1] }}">@endif
    <meta property="og:image:alt" content="{{ ! empty($ogAlt) ? $ogAlt : $siteName }}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:image" content="{{ $shareImage }}">
    @unless ($themeValues['icon'])<link rel="icon" href="{{ asset('brand/favicon.svg') }}" type="image/svg+xml">@endunless
    <link rel="icon" href="{{ $theme->icon(32) }}" sizes="32x32">
    <link rel="apple-touch-icon" href="{{ $theme->icon(180) }}">
    {{-- The installed app (home screen): name, colours, icons; the offline page and splash screens come from /sw and /splash. --}}
    <link rel="manifest" href="{{ route('forumwright.manifest') }}">
    <meta name="theme-color" content="{{ $theme->themeColor(false) }}" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="{{ $theme->themeColor(true) }}" media="(prefers-color-scheme: dark)">
    @if ($homeScreen->enabled())
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-title" content="{{ \Illuminate\Support\Str::limit($siteName, 12, '') }}">
        <meta name="apple-mobile-web-app-status-bar-style" content="default">
        {{-- Splash screens: only iPhones and iPads read these (iPads say "Macintosh"), so only they get them. --}}
        @if (preg_match('/iPhone|iPad|iPod|Macintosh/', (string) request()->userAgent()))@foreach ($homeScreen->links() as $splash)<link rel="apple-touch-startup-image" href="{{ $splash['href'] }}" media="{{ $splash['media'] }}">
        @endforeach @endif
    @endif
    @include('forumwright::partials.anew')
    @stack('head')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    {{ $theme->fonts() }}
    @if ($themeCss = $theme->css())<style id="fw-theme">{!! $themeCss !!}</style>@endif
    @if (! empty($pageCss))<style id="fw-page">{!! $pageCss !!}</style>@endif
    @if (! empty($door))<style>{!! file_get_contents(\Forumwright\Forumwright::path('resources/door/way.css')) !!}</style>@endif
    <x-forumwright::slot name="layout.head" />
</head>
<body class="min-h-screen antialiased{{ ! empty($over) ? ' pb-over' : '' }}" @if ($viewer) data-fw-in @endif @if ($arrived = \Forumwright\Support\Drafts::all()) data-fw-arrived="{{ implode(' ', $arrived) }}" @endif @if ($viewer && ! $outside && ! $viewer->time_zone_fixed) data-fw-tz="{{ \Forumwright\Members\Zones::known($viewer->time_zone) }}" data-fw-tz-url="{{ route('forumwright.settings.time-zone') }}" @endif @if (app(\Forumwright\Support\Pro::class)->has('image_editor')) data-fw-image-editor data-fw-edit-picture="{{ __('forumwright::ui.edit_picture') }}" data-fw-use-picture="{{ __('forumwright::ui.use_picture') }}" @endif data-fw-open-picture="{{ __('forumwright::ui.open_picture') }}" data-fw-viewer="{{ json_encode(__('forumwright::ui.viewer', ['n' => '{n}', 'total' => '{total}', 'name' => '{name}']), JSON_UNESCAPED_UNICODE) }}" data-fw-close="{{ __('forumwright::ui.close') }}" data-fw-ios-title="{{ __('forumwright::ui.install_ios_title') }}" data-fw-ios-share="{{ __('forumwright::ui.install_ios_step_share') }}" data-fw-ios-add="{{ __('forumwright::ui.install_ios_step_add') }}" data-fw-ios-done="{{ __('forumwright::ui.install_ios_done') }}" data-fw-app="{{ $homeScreen->enabled() ? 'on' : 'off' }}" data-fw-sw="{{ app(\Forumwright\App\ServiceWorker::class)->address() }}" data-fw-live="{{ route('forumwright.live') }}" data-fw-live-replies="{{ route('forumwright.live.replies') }}" @auth data-fw-signed-in data-fw-user="{{ auth()->id() }}" @endauth @if (\Forumwright\Live\Live::enabled()) data-fw-ws-key="{{ config('broadcasting.connections.reverb.key') }}" data-fw-ws-host="{{ config('forumwright.live.host') }}" data-fw-ws-port="{{ config('forumwright.live.port') }}" data-fw-ws-tls="{{ config('forumwright.live.tls') ? '1' : '0' }}" @endif>
    <a href="#main" class="fw-hp focus:static focus:inline-block focus:p-2">{{ __('forumwright::ui.skip') }}</a>
    @if (empty($noStage) && in_array(config('forumwright.stage'), ['alpha', 'beta', 'rc'], true))
        <p class="border-b border-fw-line bg-fw-accent-soft px-4 py-2 text-center text-sm text-balance text-fw-text" role="note"><strong>{{ __('forumwright::ui.stage_'.config('forumwright.stage')) }}</strong> {{ __('forumwright::ui.stage_note'.(config('forumwright.stage') === 'beta' ? '_beta' : '')) }}</p>
    @endif
    @if (isset($fwSeeing))@include('forumwright::door.seeing')@elseif (! $outside && $viewer && app(\Forumwright\Door\Door::class)->waiting() && app(\Forumwright\Door\Door::class)->lets($viewer))@include('forumwright::door.band')@endif
    @if (! empty($door)) {{-- signing in, joining, a new password: the form, and the community beside it --}}
        <div class="fw-way">
            <div class="fw-way-form">
                <p class="fw-way-top">@if (app(\Forumwright\View\Beside::class)->open())<a href="{{ route('forumwright.home') }}"><x-fw::icon name="chevron-left" :size="17" />{{ __('forumwright::auth.look_around') }}</a>@endif</p>
                <main id="main" class="fw-way-in">
                    @if (session('status'))<p class="fw-status mb-5" role="status">{{ session('status') }}</p>@endif
                    {{ $slot ?? '' }}
                    @yield('content')
                </main>
                <footer class="fw-way-foot">
                    <x-forumwright::slot name="layout.footer" />
                    @foreach (\Forumwright\Support\HeaderNav::atTheDoor() as $item)
                        @include('forumwright::partials.menu.foot-link')
                    @endforeach
                    @include('forumwright::partials.powered-by')
                </footer>
            </div>
            @include('forumwright::partials.beside', ['shut' => request()->routeIs('register') && ! app(\Forumwright\Access\Approvals::class)->signUpsOpen()])
        </div>
    @else
    @include($outside ? 'forumwright::door.header' : 'forumwright::partials.header')

    @includeWhen($viewer?->email_problem === 'gone' && ! request()->routeIs('forumwright.settings.email'), 'forumwright::partials.email-problem')

    @includeWhen($viewer && session()->hasAny([\Forumwright\Access\TwoFactor::LAST, \Forumwright\Access\TwoFactor::LEFT]) && ! request()->routeIs('forumwright.settings.two-factor*'), 'forumwright::partials.two-factor-left')

    <main id="main" class="{{ ! empty($full) ? '' : 'mx-auto '.(($wide ?? false) ? 'max-w-7xl' : 'max-w-5xl').' px-4 py-6' }}">
        @if (session('status'))
            <p class="fw-status mb-8 {{ ! empty($full) ? 'mx-auto mt-4 max-w-5xl' : '' }}" role="status">{{ session('status') }}</p>
        @endif
        {{ $slot ?? '' }}
        @yield('content')
    </main>

    {{-- The chat dock: on any page but Messages itself, for members with a confirmed email (desktop; phones get the chat head). Not over an article being written, nor over recovery codes. --}}
    @if (! $outside && $viewer && $viewer->hasVerifiedEmail() && ! request()->routeIs('forumwright.messages*', 'forumwright.settings.two-factor*', 'forumwright.kb.write', 'forumwright.kb.edit'))
        <livewire:forumwright.chat-dock :unread="$unread" />
    @endif

    @include('forumwright::partials.footer')
    @endif
</body>
</html>
