{{-- Signed in with a recovery code: how many are left, once. After the last one, on every page while the password is still enough. --}}
@php
    $minutes = app(\Forumwright\Access\TwoFactor::class)->lastCodeMinutes($viewer);
    $left = (int) session(\Forumwright\Access\TwoFactor::LEFT, 0);
@endphp
@if ($minutes > 0 || $left > 0)
<div class="mx-auto max-w-[75rem] px-4 py-4 sm:px-6">
<div class="fw-mail-note flex flex-wrap items-center gap-x-4 gap-y-3 rounded-2xl p-4" role="note">
    <span class="fw-mail-note-i" aria-hidden="true"><svg viewBox="0 0 24 24" width="23" height="23" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3 5 6v5.5c0 4.4 2.9 7.7 7 9.5 4.1-1.8 7-5.1 7-9.5V6zM12 8.5v4M12 16h.01"/></svg></span>
    <p class="min-w-0 flex-1 basis-60">@if ($minutes > 0)<strong>{{ __('forumwright::two_factor.last_title') }}</strong><br>{{ trans_choice('forumwright::two_factor.last_text', $minutes, ['minutes' => $minutes]) }}@else<strong>{{ trans_choice('forumwright::two_factor.codes_left', $left) }}</strong>@endif</p>
    <a href="{{ route('forumwright.settings.two-factor') }}" class="fw-btn fw-btn-primary">{{ app(\Forumwright\Access\TwoFactor::class)->title($viewer) }}</a>
</div>
</div>
@endif
