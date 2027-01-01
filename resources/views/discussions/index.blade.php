@php
    $link = fn (array $q) => $base.(($q = array_filter($q)) ? '?'.http_build_query($q) : '');
    $children = $tags->whereNotNull('parent_id')->groupBy('parent_id');
    $topLevel = $tags->filter(fn ($t) => $t->parent_id === null || ! $tags->has($t->parent_id))->values();
@endphp
@extends('forumwright::layouts.app', [
    'title' => $tag ? $tag->name.' · '.__('forumwright::discussions.discussions') : __('forumwright::discussions.discussions'),
    'description' => $tag?->description ?: ($greets ? app(\Forumwright\Settings\Welcome::class)->line($viewer !== null, false) : __('forumwright::discussions.help', ['site' => $siteName])),
    'canonical' => $canonical,
    'wide' => true,
])

@section('content')
    <section class="relative -mx-4 -mt-6 overflow-hidden bg-[#0f1a2e] px-4 pt-10 pb-20 text-white">
        <div aria-hidden="true" class="absolute inset-0" style="background: radial-gradient(circle at 12% 20%, rgba(122,162,255,.45) 0, transparent 32%), radial-gradient(circle at 88% 10%, rgba(255,184,107,.35) 0, transparent 30%), radial-gradient(circle at 60% 120%, rgba(232,93,117,.40) 0, transparent 40%)"></div>
        <div class="relative mx-auto flex max-w-6xl flex-wrap items-end justify-between gap-6">
            <div class="min-w-0 flex-[1_1_28rem]">
                <p class="text-[13px] font-bold tracking-[.1em] text-[#9fb7ec] uppercase">
                    @if ($tag)<a href="{{ route('forumwright.discussions') }}" class="inline-flex min-h-11 items-center text-inherit no-underline transition-colors hover:text-white">{{ __('forumwright::discussions.discussions') }}</a>@foreach ($above as $t) <span class="inline-block">› <a href="{{ $t->url() }}" class="inline-flex min-h-11 items-center text-inherit no-underline transition-colors hover:text-white">{{ $t->name }}</a></span>@endforeach
                    @else{{ $welcome ? $siteName : __('forumwright::discussions.eyebrow') }}@endif
                </p>
                @if ($greets)
                    @include('forumwright::partials.activity.welcome', ['feed' => false])
                @else
                <h1 class="mt-1.5 flex items-center gap-3 text-4xl font-extrabold leading-tight text-white">
                    @if ($tag)<span aria-hidden="true" class="size-4 shrink-0 rounded-full" style="background: {{ $tag->color }}"></span>@endif
                    {{ $tag ? $tag->name : __('forumwright::discussions.title') }}
                </h1>
                <p class="mt-2.5 max-w-2xl text-[17px] text-[#c9d3e6]">{{ $tag?->description ?: __('forumwright::discussions.help', ['site' => $siteName]) }}</p>
                @endif
                @includeWhen($welcome, 'forumwright::partials.activity.numbers')
            </div>
            <div class="flex flex-wrap items-center gap-3">
                @include('forumwright::partials.activity.ring', [
                    'segments' => $ring['segments'], 'total' => $tag ? $posts->total() : $ring['total'], 'caption' => __('forumwright::activity.by_tag'),
                    'label' => __('forumwright::activity.tag_ring', ['parts' => collect($ring['segments'])->map(fn ($x) => $x[0].' '.$x[1])->join(', ')]),
                ])
                @if ($tag && $viewer)
                    <form method="POST" action="{{ route('forumwright.tags.follow', $tag->slug) }}">@csrf
                        <button class="inline-flex min-h-12 items-center gap-2 rounded-2xl bg-white px-5 font-extrabold text-[#14254a] shadow-lg" aria-pressed="{{ in_array($tag->id, $followed, true) ? 'true' : 'false' }}">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="{{ in_array($tag->id, $followed, true) ? 'currentColor' : 'none' }}" stroke="currentColor" stroke-width="2.2" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s-7-4.4-9.3-9A5.3 5.3 0 0 1 12 6a5.3 5.3 0 0 1 9.3 6c-2.3 4.6-9.3 9-9.3 9z"/></svg>
                            {{ in_array($tag->id, $followed, true) ? __('forumwright::discussions.following') : __('forumwright::discussions.follow') }}
                        </button>
                    </form>
                @endif
            </div>
        </div>
    </section>

    <div class="relative mx-auto -mt-12 flex max-w-6xl flex-wrap items-start gap-5">
        {{-- Tags: a filter, with a heart to follow each one. On a phone they become a row of chips. --}}
        <aside aria-label="{{ __('forumwright::discussions.tags') }}" class="min-w-0 flex-[1_1_15rem] lg:max-w-[17.5rem]">
            <nav class="fw-card hidden p-3.5 shadow-[0_14px_36px_rgba(15,26,46,.14)] lg:block">
                <a href="{{ route('forumwright.discussions') }}" class="flex min-h-11 items-center gap-2.5 rounded-xl px-3 font-semibold no-underline {{ ! $tag && $sort !== 'following' ? 'bg-fw-accent-soft text-fw-text' : 'text-fw-text hover:bg-fw-bg' }}">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h10"/></svg>{{ __('forumwright::discussions.all') }}
                </a>
                @if ($viewer)
                    <a href="{{ route('forumwright.discussions', ['sort' => 'following']) }}" class="flex min-h-11 items-center gap-2.5 rounded-xl px-3 font-semibold no-underline {{ ! $tag && $sort === 'following' ? 'bg-fw-accent-soft text-fw-text' : 'text-fw-text hover:bg-fw-bg' }}">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s-7-4.4-9.3-9A5.3 5.3 0 0 1 12 6a5.3 5.3 0 0 1 9.3 6c-2.3 4.6-9.3 9-9.3 9z"/></svg>{{ __('forumwright::discussions.following_tags') }}
                    </a>
                @endif
                <p class="mx-3 mt-3.5 mb-1.5 text-xs font-extrabold tracking-[.08em] text-fw-muted uppercase">{{ __('forumwright::discussions.tags') }}</p>
                @if ($tags->isEmpty())
                    <div class="px-3 pb-2">@include('forumwright::discussions.partials.no-tags')</div>
                @endif
                <ul class="flex flex-col gap-0.5">
                    @foreach ($topLevel as $t)
                        @foreach ([$t, ...($children->get($t->id, collect())->all())] as $row)
                            <li class="flex items-center gap-1 {{ $row->parent_id ? 'ps-5' : '' }}">
                                <a href="{{ $row->url() }}" @if ($tag?->id === $row->id) aria-current="page" @endif class="flex min-h-10 min-w-0 flex-1 items-center gap-2.5 rounded-xl px-3 no-underline {{ $tag?->id === $row->id ? 'bg-fw-accent-soft font-bold text-fw-text' : 'font-medium text-fw-text hover:bg-fw-bg' }}">
                                    <span aria-hidden="true" class="size-2.5 shrink-0 rounded-full" style="background: {{ $row->color }}"></span>
                                    <span class="truncate">{{ $row->name }}</span>
                                    <span class="ms-auto text-xs text-fw-muted">{{ $counts[$row->id] ?: '' }}</span>
                                </a>
                                @if ($viewer)
                                    @php $on = in_array($row->id, $followed, true); @endphp
                                    <form method="POST" action="{{ route('forumwright.tags.follow', $row->slug) }}">@csrf
                                        <button class="grid size-10 place-items-center rounded-xl {{ $on ? 'text-rose-600 dark:text-rose-400' : 'text-fw-muted hover:text-fw-text' }} hover:bg-fw-bg" aria-pressed="{{ $on ? 'true' : 'false' }}" aria-label="{{ $on ? __('forumwright::discussions.unfollow_tag', ['tag' => $row->name]) : __('forumwright::discussions.follow_tag', ['tag' => $row->name]) }}">
                                            <svg width="15" height="15" viewBox="0 0 24 24" fill="{{ $on ? 'currentColor' : 'none' }}" stroke="currentColor" stroke-width="2.2" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s-7-4.4-9.3-9A5.3 5.3 0 0 1 12 6a5.3 5.3 0 0 1 9.3 6c-2.3 4.6-9.3 9-9.3 9z"/></svg>
                                        </button>
                                    </form>
                                @endif
                            </li>
                        @endforeach
                    @endforeach
                </ul>
            </nav>
            <nav aria-label="{{ __('forumwright::discussions.tags') }}" class="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1 lg:hidden">
                <a href="{{ route('forumwright.discussions') }}" class="inline-flex min-h-10 shrink-0 items-center rounded-full px-4 text-sm font-bold no-underline shadow-sm {{ ! $tag ? 'bg-fw-accent text-fw-on-accent' : 'bg-fw-surface text-fw-text' }}">{{ __('forumwright::discussions.all') }}</a>
                @foreach ($tags as $row)
                    <a href="{{ $row->url() }}" @if ($tag?->id === $row->id) aria-current="page" x-data x-init="const r = $el.getBoundingClientRect(), n = $el.parentNode, b = n.getBoundingClientRect(); n.scrollLeft += r.left + r.width / 2 - b.left - b.width / 2" @endif class="inline-flex min-h-10 shrink-0 items-center gap-2 rounded-full px-4 text-sm font-bold no-underline shadow-sm {{ $tag?->id === $row->id ? 'bg-fw-accent text-fw-on-accent' : 'bg-fw-surface text-fw-text' }}"><span aria-hidden="true" class="size-2 rounded-full" style="background: {{ $row->color }}"></span><span>@include('forumwright::discussions.partials.inside', ['t' => $row])<bdi>{{ $row->name }}</bdi></span></a>
                @endforeach
            </nav>
        </aside>

        <div class="flex min-w-0 flex-[999_1_34rem] flex-col gap-3.5">
            @if ($tag && $children->has($tag->id))
                <nav class="fw-card p-3.5 shadow-[0_14px_36px_rgba(15,26,46,.14)]" aria-label="{{ __('forumwright::discussions.inside', ['tag' => $tag->name]) }}">
                    <p class="mx-2 mb-1.5 text-xs font-extrabold tracking-[.08em] text-fw-muted uppercase">{{ __('forumwright::discussions.inside', ['tag' => $tag->name]) }}</p>
                    <ul class="grid gap-1 sm:grid-cols-2">
                        @foreach ($children->get($tag->id) as $t)
                            <li class="min-w-0"><a href="{{ $t->url() }}" class="flex min-h-14 items-center gap-3 rounded-xl px-2.5 py-2 text-fw-text no-underline hover:bg-fw-bg">
                                <span aria-hidden="true" class="grid size-9 shrink-0 place-items-center rounded-xl" style="background: color-mix(in oklab, {{ $t->color }} 16%, transparent)"><span class="size-3 rounded-full" style="background: {{ $t->color }}"></span></span>
                                <span class="min-w-0 flex-1"><span class="block truncate font-bold">{{ $t->name }}</span>@if ($t->description)<span class="block truncate text-sm text-fw-muted">{{ $t->description }}</span>@endif</span>
                                @if ($counts[$t->id])<span class="shrink-0 text-xs text-fw-muted">{{ number_format($counts[$t->id]) }}<span class="sr-only"> {{ __('forumwright::discussions.discussions') }}</span></span>@endif
                            </a></li>
                        @endforeach
                    </ul>
                </nav>
            @endif
            @if ($canStart)
                <div class="fw-card flex flex-wrap items-center gap-3 p-3.5 shadow-[0_14px_36px_rgba(15,26,46,.14)]">
                    @include('forumwright::partials.avatar', ['user' => $viewer, 'size' => 44])
                    <a href="{{ route('forumwright.discussions.create', $tag ? ['tag' => $tag->slug] : []) }}" class="flex min-h-12 min-w-0 flex-[1_1_14rem] items-center rounded-full border border-fw-line bg-fw-bg px-5 text-fw-muted no-underline hover:border-fw-accent">{{ __('forumwright::discussions.body_placeholder') }}</a>
                    <a href="{{ route('forumwright.discussions.create', $tag ? ['tag' => $tag->slug] : []) }}" class="fw-btn fw-btn-primary min-h-12">+ {{ __('forumwright::discussions.start') }}</a>
                </div>
            @endif

            <div class="flex flex-wrap items-center gap-2">
                <div role="tablist" aria-label="{{ __('forumwright::discussions.discussions') }}" class="fw-tabs fw-tabs-pills flex min-w-0 flex-[1_1_auto] gap-1.5">
                    @foreach (['latest', 'top', 'unanswered', 'following'] as $s)
                        @continue($s === 'following' && ! $viewer)
                        <a href="{{ $link(['sort' => $s === 'latest' ? null : $s, 'view' => $view === 'list' ? 'list' : null]) }}" role="tab" aria-selected="{{ $sort === $s ? 'true' : 'false' }}"
                           class="inline-flex min-h-10 shrink-0 items-center rounded-full px-4 text-sm font-bold no-underline {{ $sort === $s ? 'bg-fw-text text-fw-surface' : 'bg-fw-surface text-fw-muted shadow-sm hover:text-fw-text' }}">{{ __('forumwright::discussions.sort_'.$s) }}</a>
                    @endforeach
                </div>
                <span class="ms-auto inline-flex rounded-full bg-fw-surface p-1 shadow-sm" role="group" aria-label="{{ __('forumwright::discussions.view_cards') }} / {{ __('forumwright::discussions.view_list') }}">
                    <a href="{{ $link(['sort' => $sort === 'latest' ? null : $sort]) }}" aria-pressed="{{ $view === 'cards' ? 'true' : 'false' }}" class="inline-flex min-h-9 items-center rounded-full px-3.5 text-sm font-bold no-underline {{ $view === 'cards' ? 'bg-fw-accent-soft text-fw-text' : 'text-fw-muted hover:text-fw-text' }}">{{ __('forumwright::discussions.view_cards') }}</a>
                    <a href="{{ $link(['sort' => $sort === 'latest' ? null : $sort, 'view' => 'list']) }}" aria-pressed="{{ $view === 'list' ? 'true' : 'false' }}" class="inline-flex min-h-9 items-center rounded-full px-3.5 text-sm font-bold no-underline {{ $view === 'list' ? 'bg-fw-accent-soft text-fw-text' : 'text-fw-muted hover:text-fw-text' }}">{{ __('forumwright::discussions.view_list') }}</a>
                </span>
            </div>
            <p class="-mt-1 px-1 text-sm text-fw-muted">{{ __('forumwright::discussions.sort_'.$sort.'_help') }}</p>

            @include('forumwright::partials.live-list', ['list' => 'discussions', 'on' => ! $tag && $sort === 'latest'])
            @if ($posts->isEmpty())
                <section class="fw-card p-8 text-center">
                    <p class="text-xl font-extrabold text-fw-text">{{ __('forumwright::discussions.none') }}</p>
                    <p class="mx-auto mt-2 max-w-md text-fw-muted">{{ $sort === 'following' ? __('forumwright::discussions.none_following') : __('forumwright::discussions.none_help') }}</p>
                    @if ($canStart)<a href="{{ route('forumwright.discussions.create', $tag ? ['tag' => $tag->slug] : []) }}" class="fw-btn fw-btn-primary mt-5">+ {{ __('forumwright::discussions.start') }}</a>@endif
                </section>
            @elseif ($view === 'list')
                <ul class="fw-card divide-y divide-fw-line overflow-hidden p-0">
                    @foreach ($posts as $post)
                        @include('forumwright::discussions.partials.row', ['post' => $post])
                    @endforeach
                </ul>
            @else
                @php app(\Forumwright\Embeds\Embeds::class)->prime(collect($posts->items())->pluck('body')) @endphp
                @foreach ($posts as $post)
                    @include('forumwright::discussions.partials.card', ['post' => $post, 'voted' => isset($voted[$post->id]), 'repliedBy' => $repliers[$post->id] ?? null, 'liveCount' => $live['counts'][$post->id] ?? null, 'liveRate' => $live['perMinute'][$post->id] ?? 0])
                @endforeach
            @endif
            @if ($posts->hasPages())<div>{{ $posts->links() }}</div>@endif
        </div>

        {{-- Always there: Live now (or the quiet day so far), then what's waiting for an answer. --}}
            <aside aria-label="{{ __('forumwright::activity.happening') }}" class="flex min-w-0 flex-[1_1_17rem] flex-col gap-3.5 lg:max-w-[20rem]">
                @include('forumwright::partials.activity.live-now')
                @if ($waiting->isNotEmpty())@include('forumwright::partials.activity.waiting')@endif
                @include('forumwright::partials.sidebar.widgets', ['visible' => $sidebarPosts])
            </aside>
    </div>
@endsection
