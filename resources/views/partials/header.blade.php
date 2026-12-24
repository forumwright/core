{{-- The shared header: the same row, logo, links and buttons as forumwright.com (that site keeps an exact copy). --}}
@php
    $nav = \Forumwright\Support\HeaderNav::items();
    [$moreNav, $rowNav] = collect($nav)->partition(fn (array $item) => $item['more'] ?? false)->all();
    // Six links need a laptop (1280px); two fit on a tablet. Below that, the Menu holds them.
    $wideNav = count($nav) > 3;
    $tight = count($rowNav) + ($moreNav->isEmpty() ? 0 : 1) > 7; // closer together, or the last one runs under the search button
    $join = in_array(config('forumwright.stage'), ['alpha', 'beta', 'rc'], true) ? __('forumwright::ui.join_stage_'.config('forumwright.stage')) : __('forumwright::auth.join');
    $signUps = $viewer === null && app(\Forumwright\Access\Approvals::class)->signUpsOpen();
@endphp
<header class="fw-header border-b border-fw-line bg-fw-surface">
    <div class="mx-auto flex max-w-[75rem] items-center gap-2 px-3 py-3 sm:gap-5 sm:px-6">
        {{-- A logo keeps its size. A name takes the room there is, and gets shorter before the menu does. --}}
        @php [$theme, $logo] = [$t = app(\Forumwright\Settings\Theme::class), $t->hasOwnLogo()]; @endphp
        <a href="{{ route('forumwright.home') }}" class="flex min-w-0 items-center text-fw-text no-underline {{ $logo ? 'sm:shrink-0' : '' }}">
            @if ($logo)
                <img src="{{ $theme->logo() }}" alt="" class="fw-logo-light h-6 w-auto max-w-[min(11rem,100%)] object-contain sm:h-7 sm:max-w-[14rem] dark:hidden">
                <img src="{{ $theme->logo(true) }}" alt="" class="fw-logo-dark hidden h-6 w-auto max-w-[min(11rem,100%)] object-contain sm:h-7 sm:max-w-[14rem] dark:block">
                <span class="sr-only">{{ $siteName }}</span>
            @else
                {{-- Until there's a logo, the community goes by its own name. --}}
                <span class="fw-site-name" title="{{ $siteName }}"><span aria-hidden="true" class="fw-site-mark">{{ mb_strtoupper(grapheme_substr($siteName, 0, 1) ?: '') }}</span><bdi class="fw-head">{{ $siteName }}</bdi></span>
            @endif
        </a>
        <nav aria-label="{{ __('forumwright::ui.main_menu') }}" class="{{ $logo ? 'min-w-0 flex-1' : 'flex-[1_0_auto]' }} items-center {{ $tight ? '' : 'gap-1' }} {{ $wideNav ? 'hidden xl:flex' : 'hidden sm:flex' }}">
            @foreach ($rowNav as $item)
                <a href="{{ $item['url'] }}"{!! $item['active'] ? ' aria-current="page"' : '' !!}
                   class="whitespace-nowrap rounded-full {{ $tight ? 'px-2' : 'px-2.5 xl:px-3' }} py-2 text-[15px] font-medium no-underline {{ $item['active'] ? 'bg-fw-accent-soft text-fw-accent' : 'text-fw-text hover:bg-fw-bg' }}">{{ $item['label'] }}</a>
            @endforeach
@if ($moreNav->isNotEmpty())
                <details class="relative" x-data x-on:click.outside="$el.removeAttribute('open')" x-on:keydown.escape="$el.removeAttribute('open'); $el.firstElementChild.focus()">
                    <summary class="flex cursor-pointer list-none items-center gap-1 whitespace-nowrap rounded-full {{ $tight ? 'px-2' : 'px-2.5 xl:px-3' }} py-2 text-[15px] font-medium {{ $moreNav->contains('active', true) ? 'bg-fw-accent-soft text-fw-accent' : 'text-fw-text hover:bg-fw-bg' }}">{{ __('forumwright::ui.nav_more') }}<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></summary>
                    <div class="fw-card absolute end-0 z-40 mt-2 flex max-h-[70vh] w-56 flex-col overflow-y-auto p-1.5 shadow-xl">
                        @foreach ($moreNav as $item)
                            <a href="{{ $item['url'] }}" @if ($item['active']) aria-current="page" @endif class="rounded-lg px-3 py-2.5 font-semibold no-underline {{ $item['active'] ? 'bg-fw-accent-soft text-fw-accent' : 'text-fw-text hover:bg-fw-bg' }}">{{ $item['label'] }}</a>
                        @endforeach
                    </div>
                </details>
@endif
        </nav>
        <x-forumwright::slot name="layout.header.start" />
        <div class="ms-auto flex shrink-0 items-center gap-0.5 sm:gap-2.5">
            <a href="{{ route('forumwright.search') }}" rel="nofollow" class="fw-btn fw-btn-quiet hidden !px-2.5 sm:inline-flex" aria-label="{{ __('forumwright::search.open') }}" title="{{ __('forumwright::search.open') }}" @if (request()->routeIs('forumwright.search')) aria-current="page" @endif data-fw-search>
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
            </a>
            <x-forumwright::slot name="layout.header.end" />
            @if ($viewer)
                @if ($viewer->hasVerifiedEmail())
                    <a href="{{ route('forumwright.notifications') }}" @unless (request()->routeIs('forumwright.notifications')) aria-haspopup="dialog" data-fw-notes="{{ route('forumwright.notifications.latest', [], false) }}" data-fw-notes-text="{{ json_encode(['all' => __('forumwright::notifications.see_all'), 'failed' => __('forumwright::notifications.load_failed'), 'help' => __('forumwright::notifications.load_failed_help'), 'again' => __('forumwright::notifications.load_again')]) }}" @endunless data-fw-badge="bell" data-zero="{{ trans_choice('forumwright::notifications.bell', 0, ['count' => 0]) }}" data-one="{{ trans_choice('forumwright::notifications.bell', 1, ['count' => '{n}']) }}" data-other="{{ trans_choice('forumwright::notifications.bell', 2, ['count' => '{n}']) }}" class="fw-btn fw-btn-quiet relative !px-2.5" aria-label="{{ trans_choice('forumwright::notifications.bell', $bell, ['count' => $bell]) }}" @if (request()->routeIs('forumwright.notifications')) aria-current="page" @endif>
                        <span class="relative inline-flex" data-fw-icon><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 8a6 6 0 1 1 12 0c0 7 3 9 3 9H3s3-2 3-9M10 21h4"/></svg>@if ($bell > 0)<span data-fw-count class="absolute -end-2 -top-2.5 min-w-5 rounded-full bg-fw-danger px-1.5 text-center text-xs font-bold leading-5 text-fw-on-danger" aria-hidden="true">{{ $bell > 99 ? '99+' : $bell }}</span>@endif</span>
                    </a>
                    <a href="{{ route('forumwright.messages') }}" data-fw-badge="messages" data-one="{{ trans_choice('forumwright::ui.unread_conversations', 1, ['count' => '{n}']) }}" data-other="{{ trans_choice('forumwright::ui.unread_conversations', 2, ['count' => '{n}']) }}" class="fw-btn fw-btn-quiet relative !px-2.5 sm:!px-4" @if (request()->routeIs('forumwright.messages*')) aria-current="page" @endif>
                        <span class="relative inline-flex" data-fw-icon><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 5h16v11H8l-4 4z"/></svg>@if ($unread > 0)<span data-fw-count class="absolute -end-2 -top-2.5 min-w-5 rounded-full bg-fw-danger px-1.5 text-center text-xs font-bold leading-5 text-fw-on-danger" aria-label="{{ trans_choice('forumwright::ui.unread_conversations', $unread, ['count' => $unread]) }}">{{ $unread > 99 ? '99+' : $unread }}</span>@endif</span>
                        <span class="{{ $wideNav ? 'sr-only' : 'hidden sm:inline' }}">{{ __('forumwright::messages.title') }}</span>
                    </a>
                @endif
                @php $queued = \Forumwright\Moderation\ModQueue::canUse($viewer) ? app(\Forumwright\Moderation\ModQueue::class)->count($viewer) : null; @endphp
                <details class="relative" x-data x-on:click.outside="$el.removeAttribute('open')">
                    <summary class="flex cursor-pointer list-none items-center gap-2 rounded-full p-1 text-fw-text" @if ($queued === null) aria-label="{{ __('forumwright::ui.account_menu') }}" @else data-fw-badge="mod" data-zero="{{ __('forumwright::ui.account_menu') }}" data-one="{{ __('forumwright::ui.account_menu') }}. {{ trans_choice('forumwright::moderation.waits_all', 1, ['count' => '{n}']) }}" data-other="{{ __('forumwright::ui.account_menu') }}. {{ trans_choice('forumwright::moderation.waits_all', 2, ['count' => '{n}']) }}" aria-label="{{ __('forumwright::ui.account_menu') }}{{ $queued > 0 ? '. '.trans_choice('forumwright::moderation.waits_all', $queued, ['count' => $queued > 99 ? '99+' : $queued]) : '' }}" @endif>
                        <span class="relative inline-flex" data-fw-icon>@include('forumwright::partials.avatar', ['user' => $viewer, 'size' => 34])@if ($queued > 0)<span data-fw-count class="absolute -end-2 -top-2.5 min-w-5 rounded-full bg-amber-400 px-1.5 text-center text-xs font-bold leading-5 text-amber-950" aria-hidden="true">{{ $queued > 99 ? '99+' : $queued }}</span>@endif</span>
                        <span class="{{ $wideNav ? 'sr-only' : 'hidden max-w-[12rem] truncate sm:inline' }} font-medium">{{ $viewer->display_name }}</span>
                    </summary>
                    <div class="fw-card absolute end-0 z-40 mt-2 flex w-56 flex-col p-1.5 shadow-xl">
                        <a href="{{ route('forumwright.profile', $viewer->handle) }}" class="rounded-lg px-3 py-2.5 font-semibold text-fw-text no-underline hover:bg-fw-bg">{{ __('forumwright::ui.your_profile') }}</a>
                        @if (app(\Forumwright\Members\Connections::class)->enabled())<a href="{{ route('forumwright.connections') }}" class="rounded-lg px-3 py-2.5 font-semibold text-fw-text no-underline hover:bg-fw-bg">{{ __('forumwright::connections.connections') }}</a>@endif
                        <x-forumwright::slot name="layout.menu" :viewer="$viewer" />
                        <a href="{{ route('forumwright.settings.profile') }}" class="rounded-lg px-3 py-2.5 font-semibold text-fw-text no-underline hover:bg-fw-bg">{{ __('forumwright::ui.settings') }}</a>
                        @if ($queued !== null)
                            <a href="{{ route('forumwright.moderation') }}" class="flex items-center rounded-lg px-3 py-2.5 font-semibold text-fw-text no-underline hover:bg-fw-bg">{{ __('forumwright::moderation.nav') }}<span class="ms-auto rounded-full bg-amber-400 px-1.5 text-xs font-bold leading-5 text-amber-950" data-fw-queued @if ($queued === 0) hidden @endif>{{ $queued }}</span></a>
                        @endif
                        @can('admin.access')
                            <a href="{{ url('/admin') }}" class="rounded-lg px-3 py-2.5 font-semibold text-fw-text no-underline hover:bg-fw-bg">{{ __('forumwright::ui.admin') }}</a>
                        @endcan
                        <button type="button" hidden data-fw-install class="flex w-full items-center gap-2 rounded-lg px-3 py-2.5 text-start font-semibold text-fw-text hover:bg-fw-bg"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="6" y="2" width="12" height="20" rx="2.5"/><path d="M12 7v7m-3-3 3 3 3-3M10 18h4"/></svg>{{ __('forumwright::ui.install_app') }}</button>
                        <form method="POST" action="{{ route('logout') }}" class="border-t border-fw-line mt-1 pt-1">
                            @csrf
                            <button type="submit" class="w-full rounded-lg px-3 py-2.5 text-start font-semibold text-fw-text hover:bg-fw-bg">{{ __('forumwright::auth.sign_out') }}</button>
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
            <details class="relative {{ $wideNav ? 'xl:hidden' : 'sm:hidden' }}" x-data x-on:click.outside="$el.removeAttribute('open')">
                {{-- On a small phone with someone signed in, the Menu button is its icon (the word stays for screen readers). --}}
                <summary class="inline-flex min-h-11 min-w-11 cursor-pointer list-none items-center justify-center gap-2 rounded-full border border-fw-line bg-fw-surface font-semibold text-fw-text {{ $viewer ? 'px-2.5 sm:px-4' : 'px-4' }}">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg><span class="{{ $viewer ? 'sr-only sm:not-sr-only' : '' }}">{{ __('forumwright::ui.menu') }}</span>
                </summary>
                <div class="fw-card absolute end-0 z-40 mt-2 flex w-64 flex-col p-1.5 shadow-xl">
                    {{-- On a phone, search lives here (the header has no room for it); the / and Ctrl K shortcuts work everywhere. --}}
                    <a href="{{ route('forumwright.search') }}" rel="nofollow" class="flex items-center gap-2 rounded-lg px-3 py-3 font-semibold text-fw-text no-underline sm:hidden" data-fw-search>
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>{{ __('forumwright::search.title') }}
                    </a>
                    @foreach ($nav as $item)
                        <a href="{{ $item['url'] }}" @if ($item['active']) aria-current="page" @endif class="rounded-lg px-3 py-3 font-semibold no-underline {{ $item['active'] ? 'bg-fw-accent-soft text-fw-accent' : 'text-fw-text hover:bg-fw-bg' }}">{{ $item['label'] }}</a>
                    @endforeach
                    @guest
                        <button type="button" hidden data-fw-install class="flex w-full items-center gap-2 rounded-lg px-3 py-3 text-start font-semibold text-fw-text hover:bg-fw-bg"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="6" y="2" width="12" height="20" rx="2.5"/><path d="M12 7v7m-3-3 3 3 3-3M10 18h4"/></svg>{{ __('forumwright::ui.install_app') }}</button>
                        <div class="mt-1 flex gap-2 border-t border-fw-line p-1.5 pt-2.5">
                            <a href="{{ route('login') }}" class="flex-1 rounded-full border border-fw-line px-3 py-2.5 text-center font-semibold text-fw-text no-underline">{{ __('forumwright::auth.sign_in') }}</a>
                            @if ($signUps)
                                <a href="{{ route('register') }}" class="flex-1 rounded-full bg-fw-accent px-3 py-2.5 text-center font-semibold text-fw-on-accent no-underline">{{ $join }}</a>
                            @endif
                        </div>
                    @endguest
                </div>
            </details>
        </div>
    </div>
</header>
