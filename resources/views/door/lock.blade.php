{{-- Closed for good is no news every day: only those who run the site see this small lock. --}}
<details class="fw-lock shrink-0 sm:relative" data-fw-shuts>
    <summary class="flex min-h-11 min-w-11 cursor-pointer list-none items-center justify-center gap-1.5 rounded-full px-3 text-sm font-bold" aria-label="{{ __('forumwright::door.lock') }}" title="{{ __('forumwright::door.lock') }}"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2.5"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>@unless ($bare ?? false)<span class="hidden md:inline">{{ __('forumwright::door.lock') }}</span>@endunless</summary>
    {{-- On phones as wide as the Menu's, from edge to edge: a box that sticks out, even for a moment, moves the whole page on Android. --}}
    <div class="fw-card absolute inset-x-2.5 z-40 mt-2 grid justify-items-start gap-2 p-4 shadow-xl sm:end-auto sm:start-0 sm:w-72">
        <b>{{ __('forumwright::door.lock_title') }}</b>
        <p class="text-fw-muted">{{ __('forumwright::door.lock_line') }}</p>
        <a href="{{ route('forumwright.door.preview', ['bar' => 1]) }}" class="fw-btn fw-btn-ghost min-h-11">{{ __('forumwright::door.see') }}</a>
        @if (\Forumwright\Admin\Pages\WhoGetsIn::canAccess())<a href="{{ \Forumwright\Admin\Pages\WhoGetsIn::getUrl() }}" class="fw-btn fw-btn-quiet min-h-11">{{ __('forumwright::door.change') }}</a>@endif
    </div>
</details>
<style>.fw-lock>summary{background:color-mix(in oklab,var(--fw-ok) 16%,var(--fw-surface));color:color-mix(in oklab,var(--fw-ok) 72%,var(--fw-text))}.fw-lock>summary::-webkit-details-marker{display:none}</style>
