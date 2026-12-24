{{-- Mute or unmute one thing: a plain form. $kind, $value, $label (when not muted), $class. --}}
@auth
    @php $isMuted = app(\Forumwright\Members\Mutes::class)->has(auth()->user(), $kind, $value); @endphp
    <form method="POST" action="{{ $isMuted ? route('forumwright.mutes.destroy') : route('forumwright.mutes.store') }}">
        @csrf
        <input type="hidden" name="kind" value="{{ $kind }}"><input type="hidden" name="value" value="{{ $value }}">
        <button type="submit" class="{{ $class ?? 'w-full rounded-lg px-3 py-2.5 text-start font-semibold text-fw-text hover:bg-fw-bg' }}">@if ($icon ?? false)<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg><span class="sr-only">{{ __('forumwright::members.unmute') }} {{ $value }}</span>@else{{ $isMuted ? __('forumwright::members.unmute') : $label }}@endif</button>
    </form>
@endauth
