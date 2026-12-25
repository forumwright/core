{{-- The settings tabs, the same on every settings page. --}}
@php
    $tabs = [
        ['forumwright.settings.profile', __('forumwright::ui.tab_profile')],
        ['forumwright.settings.dossier', __('forumwright::ui.tab_professional')],
        ['forumwright.settings.notifications', __('forumwright::ui.tab_notifications')],
        ['forumwright.settings.email', __('forumwright::ui.tab_email')],
        ['forumwright.settings.muted', __('forumwright::ui.tab_muted')],
        ['forumwright.settings.data', __('forumwright::ui.tab_data')],
    ];
@endphp
<nav data-fw-tabs aria-label="{{ __('forumwright::ui.settings') }}" class="mb-5 flex gap-1 overflow-x-auto rounded-full border border-fw-line bg-fw-surface p-1 text-[15px] font-semibold shadow-sm">
    @foreach ($tabs as [$route, $label])
        @continue(! \Illuminate\Support\Facades\Route::has($route))
        @if ($route === 'forumwright.settings.data')<x-forumwright::slot name="settings.tabs" />@endif
        @php $on = request()->routeIs($route); @endphp
        <a href="{{ route($route) }}" @if ($on) aria-current="page" @endif class="flex-auto whitespace-nowrap rounded-full px-3.5 py-2 text-center no-underline {{ $on ? 'bg-fw-text text-fw-surface' : 'text-fw-muted hover:text-fw-text' }}">{{ $label }}</a>
    @endforeach
</nav>
