{{-- Live now: the thread with the most replies in the last hour, its pace and its hour as a sparkline. Real replies only. --}}
@php
    use Forumwright\Activity\Pulse;
@endphp
@if ($live['posts']->isEmpty() && isset($quiet))
    {{-- Nothing live: the same box, still, with the day so far (real numbers only) and a way to start something. --}}
    <section class="relative overflow-hidden rounded-[18px] bg-[#111827] p-4 text-[#f4f2ef] shadow-[0_10px_30px_rgba(15,26,46,.22)]" aria-labelledby="live-now">
        <div aria-hidden="true" class="pointer-events-none absolute -end-12 -top-12 size-40 rounded-full" style="background: radial-gradient(closest-side, rgba(148,163,184,.18), transparent)"></div>
        <div class="relative flex items-center gap-2"><span class="size-2.5 rounded-full bg-[#64748b]" aria-hidden="true"></span><h2 id="live-now" class="font-bold">{{ __('forumwright::activity.quiet_now') }}</h2></div>
        @if ($quiet['post'])
            <p class="relative mt-3 text-[11px] font-bold uppercase tracking-[.08em] text-[#8b93a5]">{{ __('forumwright::activity.quiet_busiest') }}</p>
            <a href="{{ $quiet['post']->url() }}" class="relative mt-1 block text-[15px] font-bold leading-snug text-white no-underline transition-colors hover:text-[#fdba74]">{{ $quiet['post']->title ?: \Illuminate\Support\Str::limit(\Forumwright\Content\RichText::plain($quiet['post']->body), 70) }}</a>
            <p class="relative mt-1.5 text-[13px] text-[#a9b1c1]">{{ trans_choice('forumwright::activity.quiet_count', $quiet['count'], ['count' => $quiet['count']]) }} · {{ trans_choice('forumwright::activity.quiet_today', $quiet['today'], ['count' => $quiet['today']]) }}</p>
            <svg viewBox="0 0 240 48" width="100%" height="48" preserveAspectRatio="none" role="img" aria-label="{{ __('forumwright::activity.quiet_spark_label') }}: {{ implode(', ', $quiet['spark']) }}" class="relative mt-2.5 block">
                <defs><linearGradient id="fw-spark-quiet" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#94a3b8" stop-opacity=".35"/><stop offset="1" stop-color="#94a3b8" stop-opacity="0"/></linearGradient></defs>
                <path d="{{ Pulse::sparkPath($quiet['spark'], true) }}" fill="url(#fw-spark-quiet)"/>
                <path d="{{ Pulse::sparkPath($quiet['spark']) }}" fill="none" stroke="#94a3b8" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke"/>
            </svg>
        @else
            <p class="relative mt-2 text-[13px] leading-relaxed text-[#a9b1c1]">{{ __('forumwright::activity.quiet_none') }}</p>
        @endif
        <p class="relative mt-3 text-[12px] text-[#8b93a5]">{{ __('forumwright::activity.quiet_how', ['count' => Pulse::MIN_REPLIES]) }}</p>
        <a href="{{ route('forumwright.discussions.create') }}" class="relative mt-3 inline-flex min-h-9 items-center gap-1.5 rounded-full bg-white/10 px-3.5 text-sm font-bold text-white no-underline hover:bg-white/15">+ {{ __('forumwright::activity.quiet_start') }}</a>
    </section>
@elseif ($live['posts']->isNotEmpty())
@php
    $top = $live['posts']->first();
    $count = $live['counts'][$top->id] ?? 0;
    $rate = $live['perMinute'][$top->id] ?? 0;
@endphp
<section class="relative overflow-hidden rounded-[18px] bg-[#111827] p-4 text-[#f4f2ef] shadow-[0_10px_30px_rgba(15,26,46,.22)]" aria-labelledby="live-now">
    <div aria-hidden="true" class="pointer-events-none absolute -end-12 -top-12 size-40 rounded-full" style="background: radial-gradient(closest-side, rgba(251,146,60,.28), transparent)"></div>
    <div class="relative flex items-center gap-2"><span class="fw-pulse" aria-hidden="true"></span><h2 id="live-now" class="font-bold">{{ __('forumwright::activity.live_now') }}</h2></div>
    <a href="{{ $top->url() }}" class="relative mt-3 block text-[15px] font-bold leading-snug text-white no-underline transition-colors hover:text-[#fdba74]">{{ $top->title }}</a>
    <p class="relative mt-1.5 text-[13px] text-[#a9b1c1]">{{ trans_choice('forumwright::activity.live_count', $count, ['count' => $count]) }}@if ($rate >= 1) · {{ __('forumwright::activity.live_rate', ['rate' => rtrim(rtrim(number_format($rate, 1), '0'), '.')]) }}@endif · {{ __('forumwright::activity.live_cools') }}</p>
    <svg viewBox="0 0 240 48" width="100%" height="48" preserveAspectRatio="none" role="img" aria-label="{{ __('forumwright::activity.spark_label') }}: {{ implode(', ', $live['spark']) }}" class="relative mt-2.5 block">
        <defs><linearGradient id="fw-spark" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#fb923c" stop-opacity=".45"/><stop offset="1" stop-color="#fb923c" stop-opacity="0"/></linearGradient></defs>
        <path d="{{ Pulse::sparkPath($live['spark'], true) }}" fill="url(#fw-spark)"/>
        <path d="{{ Pulse::sparkPath($live['spark']) }}" fill="none" stroke="#fb923c" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke" class="fw-spark-line"/>
    </svg>
    @if ($live['posts']->count() > 1)
        <p class="relative mt-3 text-[11px] font-bold uppercase tracking-[.08em] text-[#8b93a5]">{{ __('forumwright::activity.live_also') }}</p>
        <ul class="relative mt-1.5 grid gap-1.5">
            @foreach ($live['posts']->slice(1) as $p)
                <li class="flex min-w-0 items-baseline gap-2 text-sm"><a href="{{ $p->url() }}" class="min-w-0 truncate font-semibold text-[#e6e9f0] no-underline transition-colors hover:text-[#fdba74]">{{ $p->title }}</a><span class="ms-auto shrink-0 text-xs text-[#fdba74]">{{ $live['counts'][$p->id] }}</span></li>
            @endforeach
        </ul>
    @endif
</section>
@endif
