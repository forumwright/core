{{-- How many people elsewhere it was sent to, counted when it went out. Nobody: no line. --}}
@if (($post->fed_reach ?? 0) > 0)
    <p class="fw-reach"><span class="fw-reach-icon" aria-hidden="true"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="4.5" r="2.3"/><circle cx="4.5" cy="17" r="2.3"/><circle cx="19.5" cy="17" r="2.3"/><path d="M10.8 6.5 5.7 15M13.2 6.5l5.1 8.5M6.8 17h10.4"/></svg></span><span>{!! trans_choice('forumwright::sharing.reach', $post->fed_reach, ['count' => number_format($post->fed_reach)]) !!}</span></p>
@endif
