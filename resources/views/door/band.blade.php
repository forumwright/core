{{-- Before the opening day, on every page, for the few who are let in: nobody forgets that it's closed. --}}
@php $early = \Illuminate\Support\Facades\Cache::remember('forumwright:door-early', 60, fn (): int => \Forumwright\Models\User::query()->active()->people()->whereNotNull('early_in_at')->count()); @endphp
<div class="fw-band{{ ($round ?? false) ? ' is-round' : '' }}" role="note">
    <span class="fw-band-i" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="11" width="14" height="9" rx="2.5"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg></span>
    <div><b>{{ __('forumwright::door.band') }}</b><span>{{ trans_choice('forumwright::door.band_line', $early, ['n' => number_format($early)]) }}</span></div>
    <div class="fw-band-b">
        <a href="{{ route('forumwright.door.preview', ['bar' => 1]) }}">{{ __('forumwright::door.see') }}</a>
        @if (\Forumwright\Admin\Pages\WhoGetsIn::canAccess())<a href="{{ \Forumwright\Admin\Pages\WhoGetsIn::getUrl(['opening' => 1]) }}" class="is-white">{{ __('forumwright::door.open_it') }}</a>@endif
    </div>
</div>
@include('forumwright::door.band-styles')
