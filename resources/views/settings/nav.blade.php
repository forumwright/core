{{-- The settings tabs, the same on every settings page. --}}
@php
    $tabs = [
        ['forumwright.settings.profile', __('forumwright::ui.tab_profile')],
        ['forumwright.settings.dossier', __('forumwright::ui.tab_professional')],
        ['forumwright.settings.notifications', __('forumwright::ui.tab_notifications')],
        ['pro.calls.settings', __('forumwright::ui.tab_calls')],
        ['forumwright.settings.email', __('forumwright::ui.tab_email')],
        ['forumwright.settings.muted', __('forumwright::ui.tab_muted')],
        ['forumwright.settings.data', __('forumwright::ui.tab_data')],
    ];
@endphp
{{-- wire:ignore: when a settings page saves, the request is Livewire’s own, and no tab would be the current one. --}}
<nav wire:ignore aria-label="{{ __('forumwright::ui.settings') }}" class="fw-tabs fw-tabs-bar mb-5 flex border border-fw-line bg-fw-surface text-[15px] font-semibold shadow-sm">
    @foreach ($tabs as [$route, $label])
        @continue(! \Illuminate\Support\Facades\Route::has($route) || ($route === 'pro.calls.settings' && ! (app(\Forumwright\Support\Pro::class)->has('calls') && app(\Forumwright\Settings\Settings::class)->get('calls.on', true))))
        @if ($route === 'forumwright.settings.data')<x-forumwright::slot name="settings.tabs" />@endif
        @php $on = request()->routeIs($route) || ($route === 'forumwright.settings.email' && request()->routeIs('forumwright.settings.two-factor*')) || ($route === 'forumwright.settings.dossier' && request()->routeIs('forumwright.settings.resume*')); @endphp
        <a href="{{ route($route) }}" @if ($on) aria-current="page" @endif class="flex-auto whitespace-nowrap rounded-full px-3.5 py-2 text-center no-underline {{ $on ? 'bg-fw-text text-fw-surface' : 'text-fw-muted hover:text-fw-text' }}">{{ $label }}</a>
    @endforeach
</nav>
