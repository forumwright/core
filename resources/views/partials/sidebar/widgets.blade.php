{{-- The forum sidebar's widgets (Activity\Sidebar). $visible: the posts this viewer may see, for Hot discussions. --}}
@php $sb = app(\Forumwright\Activity\Sidebar::class); @endphp
@if ($sb->shows('online'))
    @php $on = $sb->online(); @endphp
    <section class="fw-card p-4" aria-labelledby="sb-online">
        <h2 id="sb-online" class="flex items-center gap-2 font-bold text-fw-text"><span class="fw-online-dot" aria-hidden="true"></span>{{ __('forumwright::activity.online_now') }}</h2>
        <p class="mt-1 text-sm text-fw-muted">{{ trans_choice('forumwright::activity.online_count', $on['count'], ['count' => number_format($on['count'])]) }}</p>
        @if ($on['people']->isNotEmpty())
            <ul class="mt-3 flex flex-wrap gap-1.5">
                @foreach ($on['people'] as $u)
                    <li class="relative"><a href="{{ route('forumwright.profile', $u->handle) }}" class="block rounded-full no-underline" title="{{ $u->display_name }}">@include('forumwright::partials.avatar', ['user' => $u, 'size' => 36])<span class="fw-online-pip" aria-hidden="true"></span><span class="sr-only">{{ $u->display_name }}</span></a></li>
                @endforeach
                @if ($on['count'] > $on['people']->count())
                    <li class="inline-flex h-9 min-w-9 items-center justify-center rounded-full bg-fw-bg px-2 text-xs font-bold text-fw-muted">+{{ number_format($on['count'] - $on['people']->count()) }}</li>
                @endif
            </ul>
        @else
            <p class="mt-2 text-sm text-fw-muted">{{ __('forumwright::activity.online_quiet') }}</p>
        @endif
        @if ($on['peak'] && $on['peak']['n'] > 1)
            <p class="mt-3 border-t border-fw-line pt-2.5 text-xs text-fw-muted">{{ __('forumwright::activity.online_peak', ['count' => number_format($on['peak']['n']), 'date' => \Forumwright\Members\Zones::reader($on['peak']['at'])->toFormattedDateString()]) }}</p>
        @endif
    </section>
@endif
@if ($sb->shows('hot') && isset($visible))
    @php $hot = $sb->hot($visible); @endphp
    @if ($hot->isNotEmpty())
        <section class="fw-card p-4" aria-labelledby="sb-hot">
            <h2 id="sb-hot" class="flex items-center gap-2 font-bold text-fw-text"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" class="text-orange-500" aria-hidden="true"><path d="M12 3s5 4.5 5 10a5 5 0 0 1-10 0c0-2.4 1.2-4 2.5-5.2.2 1.7 1 2.7 2.5 3.2C11 8.8 12 3 12 3Z"/></svg>{{ __('forumwright::activity.hot') }}</h2>
            <ol class="mt-3 grid gap-2.5">
                @foreach ($hot as $i => $p)
                    <li class="flex min-w-0 items-start gap-2.5 text-sm">
                        <span @class(['inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-lg text-xs font-extrabold', 'fw-hot-top' => $i < 3, 'bg-fw-bg text-fw-muted' => $i >= 3])>{{ $i + 1 }}</span>
                        <span class="min-w-0"><a href="{{ $p->url() }}" class="line-clamp-2 font-semibold text-fw-text no-underline hover:text-fw-accent">{{ $p->title ?: \Illuminate\Support\Str::limit(\Forumwright\Content\RichText::plain($p->body), 80) }}</a>
                            <span class="text-xs text-fw-muted">{{ trans_choice('forumwright::groups.replies', $p->replies_count, ['count' => number_format($p->replies_count)]) }}</span></span>
                    </li>
                @endforeach
            </ol>
        </section>
    @endif
@endif
@if ($sb->shows('newest') && ! in_array('newest', $skip ?? [], true))
    @php $new = $sb->newest(); @endphp
    @if ($new->isNotEmpty())
        <section class="fw-card p-4" aria-labelledby="sb-newest">
            <h2 id="sb-newest" class="font-bold text-fw-text">{{ __('forumwright::activity.newest') }}</h2>
            <ul class="mt-3 grid gap-1">
                @foreach ($new as $u)
                    <li><a href="{{ route('forumwright.profile', $u->handle) }}" class="flex min-w-0 items-center gap-2.5 rounded-xl p-1.5 text-fw-text no-underline hover:bg-fw-bg">@include('forumwright::partials.avatar', ['user' => $u, 'size' => 34])<span class="min-w-0"><span class="block truncate font-semibold">{{ $u->display_name }}</span><span class="block truncate text-[13px] text-fw-muted">{{ __('forumwright::activity.newest_joined', ['ago' => $u->created_at?->diffForHumans()]) }}</span></span></a></li>
                @endforeach
            </ul>
        </section>
    @endif
@endif
@if ($sb->shows('stats'))
    @php $st = $sb->stats(auth()->user()); @endphp
    <section class="fw-card p-4" aria-labelledby="sb-stats">
        <h2 id="sb-stats" class="font-bold text-fw-text">{{ __('forumwright::activity.stats') }}</h2>
        @php
            // A row each (icon, the whole word, the number): three tiles across cut "Discussions" off in a narrow sidebar.
            $icons = [
                'discussions' => '<path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12Z"/>',
                'replies' => '<path d="M9 14 4 9l5-5"/><path d="M4 9h10.5a5.5 5.5 0 0 1 0 11H11"/>',
                'members' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.9"/><path d="M16 3.1a4 4 0 0 1 0 7.8"/>',
            ];
        @endphp
        <dl class="mt-3 divide-y divide-fw-line overflow-hidden rounded-xl bg-fw-bg">
            @foreach (['discussions', 'replies', 'members'] as $k)
                <div class="flex min-w-0 items-center gap-3 px-3 py-2.5">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="shrink-0 text-fw-accent" aria-hidden="true">{!! $icons[$k] !!}</svg>
                    <dt class="min-w-0 flex-1 truncate text-sm text-fw-muted">{{ __('forumwright::activity.stats_'.$k) }}</dt>
                    <dd class="shrink-0 text-base font-extrabold tabular-nums text-fw-text">{{ $st[$k] >= 10000 ? number_format($st[$k] / 1000, $st[$k] >= 100000 ? 0 : 1).'k' : number_format($st[$k]) }}</dd>
                </div>
            @endforeach
        </dl>
    </section>
@endif
