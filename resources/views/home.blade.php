@extends('forumwright::layouts.app', [
    'title' => '',
    'description' => $tagline !== '' ? $tagline : __('forumwright::ui.home_guest_help', ['site' => $siteName]),
    'canonical' => $canonical,
    'wide' => true,
])

@section('content')
    {{-- Hero: the same dark band as Find groups, so the forum reads as one product. --}}
    <section class="relative -mx-4 -mt-6 overflow-hidden bg-[#0f1a2e] px-4 pt-11 pb-20 text-white">
        <div aria-hidden="true" class="absolute inset-0" style="background: radial-gradient(circle at 12% 20%, rgba(122,162,255,.45) 0, transparent 32%), radial-gradient(circle at 88% 10%, rgba(255,184,107,.35) 0, transparent 30%), radial-gradient(circle at 60% 120%, rgba(232,93,117,.40) 0, transparent 40%)"></div>
        <div class="relative mx-auto flex max-w-6xl flex-wrap items-end justify-between gap-6">
            <div class="min-w-0 flex-[1_1_26rem]">
                <p class="text-[13px] font-bold tracking-[.1em] text-[#9fb7ec] uppercase">{{ $siteName }}</p>
                @if ($viewer)
                    <h1 class="mt-1.5 text-4xl font-extrabold leading-tight text-white">{{ __('forumwright::ui.home_welcome_back', ['name' => $viewer->display_name]) }}</h1>
                    <p class="mt-2.5 text-[17px] text-[#c9d3e6]">{{ $tagline !== '' ? $tagline : __('forumwright::ui.home_member_help', ['site' => $siteName]) }}</p>
                @else
                    <h1 class="mt-1.5 text-4xl font-extrabold leading-tight text-white">{{ __('forumwright::ui.home_guest_title') }}</h1>
                    <p class="mt-2.5 text-[17px] text-[#c9d3e6]">{{ $tagline !== '' ? $tagline : __('forumwright::ui.home_guest_help', ['site' => $siteName]) }}</p>
                @endif
                <p class="mt-2 text-sm text-[#a9b6d0]">{{ trans_choice('forumwright::ui.home_members_stat', $memberCount, ['count' => number_format($memberCount)]) }} · {{ trans_choice('forumwright::ui.home_groups_stat', $groupCount, ['count' => number_format($groupCount)]) }} · {{ trans_choice('forumwright::ui.home_today_stat', $postsToday, ['count' => number_format($postsToday)]) }}</p>
                <div class="mt-5 flex flex-wrap gap-2.5">
                    @guest
                        @if (app(\Forumwright\Access\Approvals::class)->signUpsOpen())
                            <a href="{{ route('register') }}" class="inline-flex min-h-11 items-center rounded-xl bg-white px-5 font-extrabold text-[#14254a] no-underline shadow-lg">{{ __('forumwright::auth.join') }}</a>
                        @endif
                        <a href="{{ route('login') }}" class="inline-flex min-h-11 items-center rounded-xl border border-white/30 bg-white/10 px-5 font-bold text-white no-underline hover:bg-white/20">{{ __('forumwright::auth.sign_in') }}</a>
                    @else
                        <a href="{{ route('forumwright.groups') }}" class="inline-flex min-h-11 items-center rounded-xl bg-white px-5 font-extrabold text-[#14254a] no-underline shadow-lg">{{ __('forumwright::ui.home_find_groups') }}</a>
                        @if ($canCreate)
                            <a href="{{ route('forumwright.groups.create') }}" class="inline-flex min-h-11 items-center rounded-xl border border-white/30 bg-white/10 px-5 font-bold text-white no-underline hover:bg-white/20">+ {{ __('forumwright::groups.start_one') }}</a>
                        @endif
                    @endguest
                </div>
            </div>
            @php
                $weekTotal = $week['discussions'] + $week['groupPosts'] + $week['replies'];
                $segments = [[__('forumwright::activity.discussions'), $week['discussions'], '#a78bfa'], [__('forumwright::activity.group_posts'), $week['groupPosts'], '#5eead4'], [__('forumwright::activity.replies'), $week['replies'], '#60a5fa']];
            @endphp
            @include('forumwright::partials.activity.ring', [
                'segments' => $segments, 'total' => $weekTotal, 'caption' => __('forumwright::activity.week'),
                'label' => __('forumwright::activity.week_ring', ['total' => $weekTotal, 'parts' => collect($segments)->map(fn ($x) => $x[0].' '.$x[1])->join(', ')]),
            ])
        </div>
    </section>

    <x-forumwright::slot name="home.after_intro" />

    <div class="relative mx-auto -mt-12 flex max-w-6xl flex-wrap items-start gap-5">
        <div class="flex min-w-0 flex-[999_1_34rem] flex-col gap-3.5">
            @if ($groupCount === 0 && $tagCount === 0)
                <section class="fw-card p-8 text-center shadow-[0_14px_36px_rgba(15,26,46,.16)]">
                    <p class="text-xl font-extrabold text-fw-text">{{ __('forumwright::ui.home_no_groups_title') }}</p>
                    <p class="mx-auto mt-2 max-w-md text-fw-muted">{{ $canCreate ? __('forumwright::ui.home_no_groups_can') : __('forumwright::ui.home_no_groups_cannot') }}</p>
                    @if ($canCreate)
                        <a href="{{ route('forumwright.groups.create') }}" class="fw-btn fw-btn-primary mt-5">+ {{ __('forumwright::groups.start_one') }}</a>
                    @endif
                </section>
            @else
                @if ($canStart)
                    <div class="fw-card flex flex-wrap items-center gap-3 p-3.5 shadow-[0_14px_36px_rgba(15,26,46,.14)]">
                        @include('forumwright::partials.avatar', ['user' => $viewer, 'size' => 44])
                        <a href="{{ route('forumwright.discussions.create') }}" class="flex min-h-12 min-w-0 flex-[1_1_14rem] items-center rounded-full border border-fw-line bg-fw-bg px-4 text-fw-muted no-underline hover:border-fw-accent">{{ __('forumwright::discussions.body_placeholder') }}</a>
                        <a href="{{ route('forumwright.discussions.create') }}" class="fw-btn fw-btn-primary min-h-12">+ {{ __('forumwright::discussions.start') }}</a>
                    </div>
                @endif
                <div class="flex flex-wrap items-center gap-2 rounded-[18px] bg-fw-surface p-2.5 shadow-[0_14px_36px_rgba(15,26,46,.16)]" role="tablist" aria-label="{{ __('forumwright::ui.home_latest') }}">
                    <h2 class="px-2 text-lg font-extrabold text-fw-text">{{ __('forumwright::ui.home_latest') }}</h2>
                    @foreach (array_merge(['hot', 'new', 'top'], $friendsTab ? ['friends'] : []) as $s)
                        <a href="{{ request()->url().($s === 'hot' ? '' : '?sort='.$s) }}" role="tab" aria-selected="{{ $sort === $s ? 'true' : 'false' }}"
                           class="inline-flex min-h-9 items-center rounded-full px-3.5 text-sm font-bold no-underline {{ $sort === $s ? 'bg-fw-text text-fw-surface' : 'bg-fw-bg text-fw-muted hover:text-fw-text' }}">{{ $s === 'friends' ? $friendsTab : __('forumwright::groups.sort_'.$s) }}</a>
                    @endforeach
                    <span class="ms-auto hidden px-2 text-sm text-fw-muted sm:inline">{{ $sort === 'friends' ? __('forumwright::connections.feed_help') : __('forumwright::groups.sort_'.$sort.'_help') }}</span>
                </div>
                @include('forumwright::partials.live-list', ['list' => 'feed', 'on' => in_array($sort, ['hot', 'new'], true)])
                @php app(\Forumwright\Links\LinkPreviews::class)->prime(collect($posts->items())->pluck('body')) @endphp
                @forelse ($posts as $post)
                    @if ($post->isDiscussion())
                        @include('forumwright::discussions.partials.card', ['post' => $post, 'voted' => isset($voted[$post->id]), 'repliedBy' => $repliers[$post->id] ?? null, 'liveCount' => $live['counts'][$post->id] ?? null, 'liveRate' => $live['perMinute'][$post->id] ?? 0])
                    @else
                        @include('forumwright::groups.partials.post-card', ['post' => $post, 'group' => $post->group, 'voted' => isset($voted[$post->id]), 'showGroup' => true, 'liveCount' => $live['counts'][$post->id] ?? null, 'liveRate' => $live['perMinute'][$post->id] ?? 0])
                    @endif
                @empty
                    @if ($sort === 'friends')
                    <section class="fw-card p-8 text-center">
                        <p class="text-xl font-extrabold text-fw-text">{{ __('forumwright::connections.feed_empty') }}</p>
                        <p class="mx-auto mt-2 max-w-md text-fw-muted">{{ __('forumwright::connections.none_help') }}</p>
                    </section>
                    @else
                    <section class="fw-card p-8 text-center">
                        <p class="text-xl font-extrabold text-fw-text">{{ __('forumwright::ui.home_no_posts_title') }}</p>
                        <p class="mt-2 text-fw-muted">{{ __('forumwright::ui.home_no_posts_help') }}</p>
                        <a href="{{ route('forumwright.groups') }}" class="fw-btn fw-btn-primary mt-5">{{ __('forumwright::ui.home_find_groups') }}</a>
                    </section>
                    @endif
                @endforelse
                @if ($posts->hasPages())<div>{{ $posts->links() }}</div>@endif
            @endif
        </div>

        <aside class="flex min-w-0 flex-[1_1_18rem] flex-col gap-3.5 lg:max-w-[22rem]">
            @include('forumwright::partials.activity.live-now')
            @if ($waiting->isNotEmpty())
                @include('forumwright::partials.activity.waiting')
            @endif
            @if ($viewer)
                <section class="fw-card p-4">
                    <h2 class="mb-2.5 font-bold text-fw-text">{{ __('forumwright::ui.home_your_groups') }}</h2>
                    @if ($yours->isEmpty())
                        <p class="text-sm text-fw-muted">{{ __('forumwright::ui.home_none_joined') }}</p>
                        <a href="{{ route('forumwright.groups') }}" class="fw-btn fw-btn-ghost mt-3">{{ __('forumwright::ui.home_find_groups') }}</a>
                    @else
                        <ul class="flex flex-col gap-1">
                            @foreach ($yours as $g)
                                <li><a href="{{ $g->url() }}" class="flex min-w-0 items-center gap-2.5 rounded-xl p-1.5 text-fw-text no-underline hover:bg-fw-bg">@include('forumwright::groups.partials.icon', ['group' => $g, 'size' => 34, 'ring' => 0])<span class="min-w-0"><span class="block truncate font-semibold">{{ $g->name }}</span><span class="text-[13px] text-fw-muted">{{ trans_choice('forumwright::groups.members', $g->members_count, ['count' => number_format($g->members_count)]) }}</span></span></a></li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            @endif
            @if ($popular->isNotEmpty())
                <section class="fw-card p-4">
                    <h2 class="mb-2.5 font-bold text-fw-text">{{ __('forumwright::ui.home_popular_groups') }}</h2>
                    <ul class="flex flex-col gap-1">
                        @foreach ($popular as $g)
                            <li><a href="{{ $g->url() }}" class="flex min-w-0 items-center gap-2.5 rounded-xl p-1.5 text-fw-text no-underline hover:bg-fw-bg">@include('forumwright::groups.partials.icon', ['group' => $g, 'size' => 34, 'ring' => 0])<span class="min-w-0"><span class="block truncate font-semibold">{{ $g->name }}</span><span class="block truncate text-[13px] text-fw-muted">{{ $g->tagline ?: trans_choice('forumwright::groups.members', $g->members_count, ['count' => number_format($g->members_count)]) }}</span></span></a></li>
                        @endforeach
                    </ul>
                    <a href="{{ route('forumwright.groups') }}" class="mt-2 inline-block text-sm font-semibold">{{ __('forumwright::ui.home_find_groups') }} →</a>
                </section>
            @endif
            @include('forumwright::partials.sidebar.widgets', ['visible' => $sidebarPosts, 'skip' => ['newest']])
            @if ($members->isNotEmpty())
                <section class="fw-card p-4">
                    <h2 class="mb-2.5 font-bold text-fw-text">{{ __('forumwright::ui.home_newest_members') }}</h2>
                    <ul class="flex flex-col gap-1">
                        @foreach ($members as $person)
                            <li><a href="{{ route('forumwright.profile', $person->handle) }}" class="flex min-w-0 items-center gap-2.5 rounded-xl p-1.5 text-fw-text no-underline hover:bg-fw-bg">@include('forumwright::partials.avatar', ['user' => $person, 'size' => 34])<span class="min-w-0"><span class="block truncate font-semibold">{{ $person->display_name }}</span><span class="block truncate text-[13px] text-fw-muted"><bdi dir="ltr">{{ '@'.$person->handle }}</bdi></span></span></a></li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </aside>
    </div>
@endsection
