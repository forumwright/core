{{-- On top of what visitors see, for somebody who is let in and looks at it. --}}
<div class="fw-band is-seeing" role="note">
    <span class="fw-band-i" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg></span>
    <div><b>{{ __('forumwright::door.seeing') }}</b><span>{{ __('forumwright::door.seeing_line') }}</span></div>
    <div class="fw-band-b"><a href="{{ $fwSeeing }}" class="is-white">{{ __('forumwright::door.back') }}</a></div>
</div>
@include('forumwright::door.band-styles')
