@php
    $chip = fn ($l) => $l ? '<span class="grid size-5 place-items-center rounded-full text-white" style="background: '.e($l->color).'" aria-hidden="true">'.view('forumwright::partials.connection-icon', ['icon' => $l->icon, 'size' => 12])->render().'</span>' : '';
    $first = $labels->first();
@endphp
<div class="relative" x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape.window="open = false">
    @if ($state === 'none' && $labels->count() === 1)
        <button type="button" wire:click="ask({{ $first->id }})" wire:loading.attr="disabled" class="fw-btn fw-btn-primary inline-flex items-center gap-2">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><circle cx="9" cy="8" r="4"/><path d="M2 21c0-4 3-6 7-6s7 2 7 6M19 8v6M16 11h6"/></svg>
            {{ __('forumwright::connections.add', ['label' => mb_strtolower($first->name)]) }}
        </button>
    @elseif ($state === 'none')
        <button type="button" x-on:click="open = ! open" x-bind:aria-expanded="open" aria-haspopup="menu" class="fw-btn fw-btn-primary inline-flex items-center gap-2">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><circle cx="9" cy="8" r="4"/><path d="M2 21c0-4 3-6 7-6s7 2 7 6M19 8v6M16 11h6"/></svg>
            {{ __('forumwright::connections.add', ['label' => mb_strtolower($first->name)]) }} <span aria-hidden="true">▾</span>
        </button>
        <div x-show="open" x-cloak role="menu" class="fw-card fixed inset-x-3 bottom-3 z-50 max-h-[70vh] overflow-y-auto sm:absolute sm:inset-x-auto sm:bottom-auto sm:end-0 sm:top-full sm:mt-2 sm:max-h-none sm:overflow-visible sm:w-72 p-2 shadow-xl">
            <p class="px-2.5 pb-1.5 pt-1 text-xs font-bold uppercase tracking-[.06em] text-fw-muted">{{ __('forumwright::connections.add_as', ['name' => \Illuminate\Support\Str::before($name, ' ') ?: $name]) }}</p>
            @foreach ($labels as $l)
                <button type="button" role="menuitem" wire:click="ask({{ $l->id }})" x-on:click="open = false" class="flex w-full items-center gap-3 rounded-xl px-2.5 py-2 text-start hover:bg-fw-bg">
                    <span class="grid size-9 shrink-0 place-items-center rounded-xl text-white" style="background: {{ $l->color }}" aria-hidden="true">@include('forumwright::partials.connection-icon', ['icon' => $l->icon, 'size' => 17])</span>
                    <span class="font-bold text-fw-text">{{ $l->name }}</span>
                </button>
            @endforeach
            <p class="m-1 mt-1.5 rounded-lg bg-fw-bg px-2.5 py-2 text-xs text-fw-muted">{{ __('forumwright::connections.menu_help', ['name' => \Illuminate\Support\Str::before($name, ' ') ?: $name]) }}</p>
        </div>
    @elseif ($state === 'out')
        <button type="button" wire:click="withdraw" data-fw-confirm="{{ __('forumwright::connections.cancel') }}?" data-fw-confirm-ok="{{ __('forumwright::connections.cancel') }}" class="fw-btn fw-btn-ghost inline-flex items-center gap-2">
            <span aria-hidden="true">✓</span> {{ __('forumwright::connections.requested', ['label' => $label?->name]) }}
        </button>
    @elseif ($state === 'in')
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" wire:click="accept(null)" class="fw-btn fw-btn-primary">{{ __('forumwright::connections.accept') }}@if ($label) · {{ $label->name }}@endif</button>
            @if ($labels->count() > 1)
                <button type="button" x-on:click="open = ! open" x-bind:aria-expanded="open" aria-haspopup="menu" class="fw-btn fw-btn-ghost">{{ __('forumwright::connections.accept_as') }} <span aria-hidden="true">▾</span></button>
                <div x-show="open" x-cloak role="menu" class="fw-card fixed inset-x-3 bottom-3 z-50 max-h-[70vh] overflow-y-auto sm:absolute sm:inset-x-auto sm:bottom-auto sm:end-0 sm:top-full sm:mt-2 sm:max-h-none sm:overflow-visible sm:w-60 p-2 shadow-xl">
                    @foreach ($labels as $l)
                        <button type="button" role="menuitem" wire:click="accept({{ $l->id }})" x-on:click="open = false" class="flex w-full items-center gap-3 rounded-xl px-2.5 py-2 text-start hover:bg-fw-bg">
                            <span class="grid size-8 shrink-0 place-items-center rounded-xl text-white" style="background: {{ $l->color }}" aria-hidden="true">@include('forumwright::partials.connection-icon', ['icon' => $l->icon, 'size' => 15])</span>
                            <span class="font-bold text-fw-text">{{ $l->name }}</span>
                        </button>
                    @endforeach
                </div>
            @endif
            <button type="button" wire:click="withdraw" aria-label="{{ __('forumwright::connections.decline_label', ['name' => $name]) }}" title="{{ __('forumwright::connections.decline') }}" class="fw-btn fw-btn-ghost !px-3">×</button>
        </div>
    @else
        <button type="button" x-on:click="open = ! open" x-bind:aria-expanded="open" aria-haspopup="menu" class="fw-btn fw-btn-ghost inline-flex items-center gap-2">
            {!! $chip($label) !!} {{ $label?->nameFor($subjectId, $userId) }} <span aria-hidden="true">▾</span>
        </button>
        <div x-show="open" x-cloak role="menu" class="fw-card fixed inset-x-3 bottom-3 z-50 max-h-[70vh] overflow-y-auto sm:absolute sm:inset-x-auto sm:bottom-auto sm:end-0 sm:top-full sm:mt-2 sm:max-h-none sm:overflow-visible sm:w-64 p-1.5 shadow-xl">
            @if ($adminSet)
                <p class="px-3 py-2.5 text-sm text-fw-muted">{{ __('forumwright::connections.admin_set') }}</p>
            @else
                <button type="button" role="menuitem" wire:click="remove" x-on:click="open = false" data-fw-confirm-danger data-fw-confirm="{{ __('forumwright::connections.remove_confirm', ['name' => $name]) }}" data-fw-confirm-ok="{{ __('forumwright::connections.remove') }}" class="w-full rounded-lg px-3 py-2.5 text-start font-semibold text-fw-danger hover:bg-fw-bg">{{ __('forumwright::connections.remove') }}</button>
            @endif
        </div>
    @endif
    @if ($error !== '')<p class="fw-error absolute end-0 mt-2 w-64" role="alert">{{ $error }}</p>@endif
</div>
