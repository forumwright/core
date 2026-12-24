{{-- On a card: the thread is live (replies coming fast). $liveCount replies in the last hour, $liveRate per minute. --}}
<p class="mb-2.5 flex flex-wrap items-center gap-2 text-[13px]">
    <span class="fw-live-chip"><span class="fw-pulse" aria-hidden="true"></span>{{ __('forumwright::activity.live') }}</span>
    <span class="font-semibold text-fw-text">{{ trans_choice('forumwright::activity.live_count', $liveCount, ['count' => $liveCount]) }}@if (($liveRate ?? 0) >= 1) · {{ __('forumwright::activity.live_rate', ['rate' => rtrim(rtrim(number_format($liveRate, 1), '0'), '.')]) }}@endif</span>
</p>
