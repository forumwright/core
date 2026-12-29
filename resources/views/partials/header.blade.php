{{-- The header. $abroad: a page of ours on another address gets it for the member who is signed in here (Here\HereController): what
     extensions add stays out, their scripts aren't there; and no form token goes along. $alive: the bell works from there. --}}
@php
    $abroad ??= null;
    // The owner's own menu, or what the site shows by itself. The menu builder's picture brings one that isn't live.
    $own = isset($tried) ? $tried['items'] : \Forumwright\Support\HeaderNav::own();
    $nav = $own ?? \Forumwright\Support\HeaderNav::byItself();
    [$moreNav, $rowNav] = collect($nav)->partition(fn (array $item) => $item['more'] ?? false)->all();
    // Six links need a laptop (1280px); three fit on a tablet held upright (768px), closer together there. Below that, the Menu holds them.
    $wideNav = $own !== null || count($nav) > 3;
    $tight = count($rowNav) + ($moreNav->isEmpty() ? 0 : 1) > 7; // closer together, or the last one runs under the search button
    $join = \Forumwright\Support\HeaderNav::joinWord();
    $signUps = $viewer === null && app(\Forumwright\Access\Approvals::class)->signUpsOpen();
    $lock = $abroad === null && ! isset($tried) && \Forumwright\Support\HeaderNav::locked(); // only for whoever runs the site: the builder's picture shows what others see
    if ($own !== null) {
        $beside = \Forumwright\Support\HeaderNav::beside($siteName, $viewer !== null, $signUps ? $join : null, lock: $lock, bare: $abroad !== null);
        $over = [1280 => \Forumwright\Menu\Room::over($own, 1280, $beside), 1024 => \Forumwright\Menu\Room::over($own, 1024, $beside)];
        $few = count($own) <= 3 && \Forumwright\Menu\Room::over($own, 640, \Forumwright\Support\HeaderNav::beside($siteName, $viewer !== null, $signUps ? $join : null, true, $lock, $abroad !== null)) === []; // so few fit on a tablet, too
    }
@endphp
<header class="fw-header border-b border-fw-line bg-fw-surface{{ $own !== null ? ' relative' : '' }}">
    <div class="mx-auto flex max-w-[75rem] items-center gap-2 px-3 py-3 sm:gap-5 sm:px-6 {{ $wideNav ? '' : 'md:gap-3 lg:gap-5' }}">
        {{-- A logo keeps its size. A name takes the room there is, and gets shorter before the menu does. --}}
        @php [$theme, $logo] = [$t = app(\Forumwright\Settings\Theme::class), $t->hasOwnLogo()]; @endphp
        <a href="{{ $abroad === null ? route('forumwright.home') : $abroad.'/' }}" class="flex min-w-0 items-center text-fw-text no-underline {{ $logo ? 'sm:shrink-0' : '' }}">
            @if ($logo)
                <img src="{{ $theme->logo() }}" alt="" class="fw-logo-light h-6 w-auto max-w-[min(11rem,100%)] object-contain sm:h-7 sm:max-w-[14rem] dark:hidden">
                <img src="{{ $theme->logo(true) }}" alt="" class="fw-logo-dark hidden h-6 w-auto max-w-[min(11rem,100%)] object-contain sm:h-7 sm:max-w-[14rem] dark:block">
                <span class="sr-only">{{ $siteName }}</span>
            @else
                {{-- Until there's a logo, the community goes by its own name. --}}
                <span class="fw-site-name" title="{{ $siteName }}"><span aria-hidden="true" class="fw-site-mark">{{ mb_strtoupper(grapheme_substr($siteName, 0, 1) ?: '') }}</span><bdi class="fw-head">{{ $siteName }}</bdi></span>
            @endif
        </a>
        @includeWhen($lock, 'forumwright::door.lock', ['bare' => $own !== null || count($nav) > 4])
@if ($own !== null)
@include('forumwright::partials.menu.row', ['items' => $own])
@else
        <nav aria-label="{{ __('forumwright::ui.main_menu') }}" class="{{ $logo ? 'min-w-0 flex-1' : 'flex-[1_0_auto]' }} items-center {{ $tight ? '' : 'gap-1' }} {{ $wideNav ? 'hidden xl:flex' : 'hidden md:flex' }}">
            @foreach ($rowNav as $item)
                <a href="{{ $item['url'] }}"{!! $item['active'] ? ' aria-current="page"' : '' !!}
                   class="whitespace-nowrap rounded-full {{ $tight ? 'px-2' : 'px-2.5 md:px-2 lg:px-2.5 xl:px-3' }} py-2 text-[15px] font-medium no-underline {{ $item['active'] ? 'bg-fw-accent-soft text-fw-accent' : 'text-fw-text hover:bg-fw-bg' }}">{{ $item['label'] }}</a>
            @endforeach
@if ($moreNav->isNotEmpty())
                <details class="relative" data-fw-shuts>
                    <summary class="flex cursor-pointer list-none items-center gap-1 whitespace-nowrap rounded-full {{ $tight ? 'px-2' : 'px-2.5 xl:px-3' }} py-2 text-[15px] font-medium {{ $moreNav->contains('active', true) ? 'bg-fw-accent-soft text-fw-accent' : 'text-fw-text hover:bg-fw-bg' }}">{{ __('forumwright::ui.nav_more') }}<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></summary>
                    <div class="fw-card absolute end-0 z-40 mt-2 flex max-h-[70vh] w-56 flex-col overflow-y-auto p-1.5 shadow-xl">
                        @foreach ($moreNav as $item)
                            <a href="{{ $item['url'] }}" @if ($item['active']) aria-current="page" @endif class="rounded-lg px-3 py-2.5 font-semibold no-underline {{ $item['active'] ? 'bg-fw-accent-soft text-fw-accent' : 'text-fw-text hover:bg-fw-bg' }}">{{ $item['label'] }}</a>
                        @endforeach
                    </div>
                </details>
@endif
        </nav>
@endif
        @if ($abroad === null)<x-forumwright::slot name="layout.header.start" />@endif
        <div class="ms-auto flex shrink-0 items-center gap-0.5 sm:gap-2.5 {{ $wideNav ? '' : 'md:gap-1 lg:gap-2.5' }}">
            <a href="{{ route('forumwright.search') }}" rel="nofollow" class="fw-btn fw-btn-quiet hidden !px-2.5 sm:inline-flex" aria-label="{{ __('forumwright::search.open') }}" title="{{ __('forumwright::search.open') }}" @if (request()->routeIs('forumwright.search')) aria-current="page" @endif data-fw-search>
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
            </a>
            @if ($abroad === null)<x-forumwright::slot name="layout.header.end" />@endif
            @if ($viewer)
                @if ($viewer->hasVerifiedEmail())
                    <a href="{{ route('forumwright.notifications') }}" @unless (request()->routeIs('forumwright.notifications') || ($abroad !== null && ! $alive)) aria-haspopup="dialog" data-fw-notes="{{ $abroad === null ? route('forumwright.notifications.latest', [], false) : route('forumwright.here.notes') }}" @if ($abroad !== null) data-fw-do="{{ route('forumwright.here.act') }}" @endif data-fw-notes-text="{{ json_encode(['all' => __('forumwright::notifications.see_all'), 'failed' => __('forumwright::notifications.load_failed'), 'help' => __('forumwright::notifications.load_failed_help'), 'again' => __('forumwright::notifications.load_again')]) }}" @endunless data-fw-badge="bell" data-zero="{{ trans_choice('forumwright::notifications.bell', 0, ['count' => 0]) }}" data-one="{{ trans_choice('forumwright::notifications.bell', 1, ['count' => '{n}']) }}" data-other="{{ trans_choice('forumwright::notifications.bell', 2, ['count' => '{n}']) }}" class="fw-btn fw-btn-quiet relative !px-2.5" aria-label="{{ trans_choice('forumwright::notifications.bell', $bell, ['count' => $bell]) }}" @if (request()->routeIs('forumwright.notifications')) aria-current="page" @endif>
                        <span class="relative inline-flex" data-fw-icon><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 8a6 6 0 1 1 12 0c0 7 3 9 3 9H3s3-2 3-9M10 21h4"/></svg>@if ($bell > 0)<span data-fw-count class="absolute -end-2 -top-2.5 min-w-5 rounded-full bg-fw-danger px-1.5 text-center text-xs font-bold leading-5 text-fw-on-danger" aria-hidden="true">{{ $bell > 99 ? '99+' : $bell }}</span>@endif</span>
                    </a>
                    <a href="{{ route('forumwright.messages') }}" data-fw-badge="messages" data-zero="{{ __('forumwright::messages.title') }}" data-one="{{ __('forumwright::messages.title') }}. {{ trans_choice('forumwright::ui.unread_conversations', 1, ['count' => '{n}']) }}" data-other="{{ __('forumwright::messages.title') }}. {{ trans_choice('forumwright::ui.unread_conversations', 2, ['count' => '{n}']) }}" class="fw-btn fw-btn-quiet relative !px-2.5 lg:!px-4" aria-label="{{ __('forumwright::messages.title') }}{{ $unread > 0 ? '. '.trans_choice('forumwright::ui.unread_conversations', $unread, ['count' => $unread > 99 ? '99+' : $unread]) : '' }}" @if (request()->routeIs('forumwright.messages*')) aria-current="page" @endif>
                        <span class="relative inline-flex" data-fw-icon><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 5h16v11H8l-4 4z"/></svg>@if ($unread > 0)<span data-fw-count class="absolute -end-2 -top-2.5 min-w-5 rounded-full bg-fw-danger px-1.5 text-center text-xs font-bold leading-5 text-fw-on-danger" aria-hidden="true">{{ $unread > 99 ? '99+' : $unread }}</span>@endif</span>
                        <span class="{{ $wideNav ? 'sr-only' : 'hidden lg:inline' }}">{{ __('forumwright::messages.title') }}</span>
                    </a>
                @endif
                @php $account = __('forumwright::ui.account_of', ['name' => $viewer->display_name]); $queued = $abroad === null && \Forumwright\Moderation\ModQueue::canUse($viewer) ? app(\Forumwright\Moderation\ModQueue::class)->count($viewer) : null; @endphp
                <details class="relative" data-fw-shuts>
                    <summary class="flex cursor-pointer list-none items-center gap-2 rounded-full p-1 text-fw-text" @if ($queued === null) aria-label="{{ $account }}" @else data-fw-badge="mod" data-zero="{{ $account }}" data-one="{{ $account }}. {{ trans_choice('forumwright::moderation.waits_all', 1, ['count' => '{n}']) }}" data-other="{{ $account }}. {{ trans_choice('forumwright::moderation.waits_all', 2, ['count' => '{n}']) }}" aria-label="{{ $account }}{{ $queued > 0 ? '. '.trans_choice('forumwright::moderation.waits_all', $queued, ['count' => $queued > 99 ? '99+' : $queued]) : '' }}" @endif>
                        <span class="relative inline-flex" data-fw-icon aria-hidden="true">@include('forumwright::partials.avatar', ['user' => $viewer, 'size' => 34])@if ($queued > 0)<span data-fw-count class="absolute -end-2 -top-2.5 min-w-5 rounded-full bg-amber-400 px-1.5 text-center text-xs font-bold leading-5 text-amber-950" aria-hidden="true">{{ $queued > 99 ? '99+' : $queued }}</span>@endif</span>
                        <span class="{{ $wideNav ? 'sr-only' : 'hidden max-w-[12rem] truncate lg:inline' }} font-medium" aria-hidden="true">{{ $viewer->display_name }}</span>
                    </summary>
                    <div class="fwk-links fw-card absolute end-0 z-40 mt-2 flex w-60 flex-col p-1.5 shadow-xl">
                        <x-fw::menu-link :href="route('forumwright.profile', $viewer->handle)" icon="user">{{ __('forumwright::ui.your_profile') }}</x-fw::menu-link>
                        @if (app(\Forumwright\Members\Connections::class)->enabled())<x-fw::menu-link :href="route('forumwright.connections')" icon="users">{{ __('forumwright::connections.connections') }}</x-fw::menu-link>@endif
                        @if ($abroad === null)<x-forumwright::slot name="layout.menu" :viewer="$viewer" />@endif
                        <x-fw::menu-link :href="route('forumwright.settings.profile')" icon="sliders" active="forumwright.settings.*">{{ __('forumwright::ui.settings') }}</x-fw::menu-link>
                        @if ($queued !== null)
                            <x-fw::menu-link :href="route('forumwright.moderation')" icon="flag" active="forumwright.moderation*">{{ __('forumwright::moderation.nav') }}<x-slot:end><span class="block rounded-full bg-amber-400 px-1.5 text-xs font-bold leading-5 text-amber-950" data-fw-queued @if ($queued === 0) hidden @endif>{{ $queued }}</span></x-slot></x-fw::menu-link>
                        @endif
                        @can('admin.access')
                            <x-fw::menu-link :href="url('/admin')" icon="shield">{{ __('forumwright::ui.admin') }}</x-fw::menu-link>
                        @endcan
                        @if ($abroad === null)<x-fw::menu-link icon="install" hidden data-fw-install>{{ __('forumwright::ui.install_app') }}</x-fw::menu-link>@endif
                        <form method="POST" action="{{ route($abroad === null ? 'logout' : 'forumwright.here.leave') }}" class="border-t border-fw-line mt-1 pt-1">
                            @if ($abroad === null)@csrf
                            @else<input type="hidden" name="back" value="/">
                            @endif
                            <x-fw::menu-link type="submit" icon="sign-out">{{ __('forumwright::auth.sign_out') }}</x-fw::menu-link>
                        </form>
                    </div>
                </details>
            @else
                <a href="{{ route('login') }}" class="hidden whitespace-nowrap px-3 py-2.5 text-[15px] font-semibold text-fw-text no-underline sm:inline-block">{{ __('forumwright::auth.sign_in') }}</a>
                @if ($signUps)
                    <a href="{{ route('register') }}" class="hidden whitespace-nowrap rounded-full bg-fw-accent px-[18px] py-[11px] text-[15px] font-semibold text-fw-on-accent no-underline hover:opacity-90 sm:inline-block">{{ $join }}</a>
                @endif
            @endif
            {{-- Menu: the links (and, signed out, Sign in / Join) on screens too narrow for the row. --}}
            <details class="{{ $own !== null ? ($few ? 'sm:hidden' : 'lg:hidden') : 'relative '.($wideNav ? 'xl:hidden' : 'md:hidden') }}" data-fw-shuts>
                {{-- On a small phone with someone signed in, the Menu button is its icon (the word stays for screen readers). --}}
                <summary class="inline-flex min-h-11 min-w-11 cursor-pointer list-none items-center justify-center gap-2 rounded-full border border-fw-line bg-fw-surface font-semibold text-fw-text {{ $viewer ? 'px-2.5 sm:px-4' : 'px-4' }}">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg><span class="{{ $viewer ? 'sr-only sm:not-sr-only' : '' }}">{{ __('forumwright::ui.menu') }}</span>
                </summary>
                <div class="fwk-links fw-card {{ $own !== null ? 'fw-phone' : 'absolute end-0 z-40 mt-2 flex w-64 flex-col p-1.5 shadow-xl' }}">
                    {{-- On a phone, search lives here (the header has no room for it); the / and Ctrl K shortcuts work everywhere. --}}
                    <x-fw::menu-link :href="route('forumwright.search')" icon="search" rel="nofollow" class="sm:hidden" data-fw-search>{{ __('forumwright::search.title') }}</x-fw::menu-link>
@if ($own !== null)
@include('forumwright::partials.menu.phone', ['items' => $own])
@else
                    @foreach ($nav as $item)
                        <x-fw::menu-link :href="$item['url']" :icon="$item['icon']" :active="$item['active']">{{ $item['label'] }}</x-fw::menu-link>
                    @endforeach
@endif
                    @guest
                        <x-fw::menu-link icon="install" hidden data-fw-install>{{ __('forumwright::ui.install_app') }}</x-fw::menu-link>
                        <div class="mt-1 flex flex-wrap gap-2 border-t border-fw-line p-1.5 pt-2.5">
                            <a href="{{ route('login') }}" class="flex-auto whitespace-nowrap rounded-full border border-fw-line px-3 py-2.5 text-center font-semibold text-fw-text no-underline">{{ __('forumwright::auth.sign_in') }}</a>
                            @if ($signUps)
                                <a href="{{ route('register') }}" class="flex-auto whitespace-nowrap rounded-full bg-fw-accent px-3 py-2.5 text-center font-semibold text-fw-on-accent no-underline">{{ $join }}</a>
                            @endif
                        </div>
                    @endguest
                </div>
            </details>
        </div>
    </div>
</header>
