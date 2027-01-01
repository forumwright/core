{{-- The header of the few pages a closed community still shows: its name, and nothing that leads inside. --}}
@php $theme = app(\Forumwright\Settings\Theme::class); @endphp
<header class="fw-header border-b border-fw-line bg-fw-surface">
    <div class="mx-auto flex min-h-16 max-w-[75rem] items-center gap-2 px-3 py-3 sm:px-6">
        <a href="{{ isset($abroad) ? $abroad.'/' : route('forumwright.home') }}" class="flex min-w-0 items-center text-fw-text no-underline">
            @if ($theme->hasOwnLogo())
                <img src="{{ $theme->logo() }}" alt="{{ $siteName }}" class="fw-logo-light h-7 w-auto max-w-full object-contain dark:hidden"><img src="{{ $theme->logo(true) }}" alt="{{ $siteName }}" class="fw-logo-dark hidden h-7 w-auto max-w-full object-contain dark:block">
            @else
                <span class="fw-site-name"><span aria-hidden="true" class="fw-site-mark">{{ mb_strtoupper(grapheme_substr($siteName, 0, 1) ?: '') }}</span><bdi class="fw-head">{{ $siteName }}</bdi></span>
            @endif
        </a>
        @if (auth()->guest() && ! request()->routeIs('login', 'register', 'password.*'))
            @php $approvals = app(\Forumwright\Access\Approvals::class); @endphp
            <div class="ms-auto flex shrink-0 items-center gap-1 sm:gap-2.5">
                <a href="{{ route('login') }}" class="inline-flex min-h-11 items-center whitespace-nowrap px-2 font-semibold text-fw-text no-underline sm:px-3">{{ __('forumwright::auth.sign_in') }}</a>
                @if ($approvals->signUpsOpen())<a href="{{ route('register') }}" class="fw-btn fw-btn-primary min-h-11 whitespace-nowrap">{{ __($approvals->requiredForNewMembers() ? 'forumwright::door.ask' : 'forumwright::auth.join') }}</a>@endif
            </div>
        @endif
    </div>
</header>
