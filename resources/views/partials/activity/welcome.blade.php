{{-- The greeting on the front page and the line under it. $feed: the activity feed's words, not the discussions'. A very long name breaks
     instead of running off a phone. Whoever may change the site gets a pencil and changes both right here. --}}
@php
    $words = app(\Forumwright\Settings\Welcome::class);
    $may = $viewer?->can('settings.manage') ?? false;
@endphp
@if ($may)<div x-data="{ open: @js($errors->welcome->any()), show(on) { this.open = on; this.$nextTick(() => requestAnimationFrame(() => (on ? [...this.$root.querySelectorAll('textarea')].find((t) => t.offsetParent) : this.$refs.pencil)?.focus())); } }">
<div class="flex items-start gap-3" x-show="! open">@endif
<h1 class="mt-1.5 min-w-0 text-4xl font-extrabold leading-tight text-white [overflow-wrap:anywhere]">{{ $words->headline($viewer, $feed) }}</h1>
@if ($may)
    <button type="button" x-ref="pencil" x-on:click="show(true)" class="mt-1 grid size-11 shrink-0 cursor-pointer place-items-center rounded-full border border-white/25 bg-white/10 text-white transition-colors hover:bg-white/25" aria-label="{{ __('forumwright::welcome.edit') }}" title="{{ __('forumwright::welcome.edit') }}">
        <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg>
    </button>
</div>
@endif
<p class="mt-2.5 max-w-2xl text-[17px] text-white/80"@if ($may) x-show="! open"@endif>{{ $words->line($viewer !== null, $feed) }}</p>
@if ($may)
    @include('forumwright::partials.activity.welcome-edit')
</div>
@endif
