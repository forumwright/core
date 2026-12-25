@php $siteName = (string) app(\Forumwright\Settings\Settings::class)->get('site.name', config('app.name')); @endphp
@extends('forumwright::layouts.app', [
    'title' => __('forumwright::groups.groups'),
    'description' => trans_choice('forumwright::groups.find_help', $groups->count(), ['site' => $siteName]),
    'canonical' => route('forumwright.groups'),
    'wide' => true,
])

@section('content')
    <section class="relative -mx-4 -mt-6 overflow-hidden bg-[#0f1a2e] px-4 pt-11 pb-20 text-white">
        <div aria-hidden="true" class="absolute inset-0" style="background: radial-gradient(circle at 12% 20%, rgba(122,162,255,.45) 0, transparent 32%), radial-gradient(circle at 88% 10%, rgba(255,184,107,.35) 0, transparent 30%), radial-gradient(circle at 60% 120%, rgba(232,93,117,.40) 0, transparent 40%)"></div>
        <div class="relative mx-auto flex max-w-6xl flex-wrap items-end justify-between gap-6">
            <div class="min-w-0 flex-[1_1_26rem]">
                <p class="text-[13px] font-bold tracking-[.1em] text-[#9fb7ec] uppercase">{{ __('forumwright::groups.groups') }}</p>
                <h1 class="mt-1.5 text-4xl font-extrabold leading-tight text-white">{{ __('forumwright::groups.find_title') }}</h1>
                <p class="mt-2.5 text-[17px] text-[#c9d3e6]">{{ trans_choice('forumwright::groups.find_help', $groups->count(), ['site' => $siteName]) }}</p>
                <form method="GET" action="{{ route('forumwright.groups') }}" role="search" class="mt-5 flex max-w-xl items-center gap-2.5 rounded-2xl bg-white p-1.5 ps-4 shadow-[0_10px_30px_rgba(0,0,0,.25)]">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#5a6474" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
                    <label for="gq" class="sr-only">{{ __('forumwright::groups.search') }}</label>
                    <input id="gq" name="q" type="search" value="{{ $term }}" placeholder="{{ __('forumwright::groups.search') }}" class="min-h-11 min-w-0 flex-1 bg-transparent text-base text-[#1c2330] outline-none">
                    <button type="submit" class="fw-btn fw-btn-primary min-h-11 rounded-xl px-4">{{ __('forumwright::groups.search_button') }}</button>
                </form>
            </div>
            <div class="flex flex-wrap gap-3">
                <div class="min-w-32 rounded-2xl border border-white/20 bg-white/10 px-4 py-3.5"><p class="text-2xl font-extrabold">{{ number_format($totalMembers) }}</p><p class="mt-0.5 text-[13px] text-[#c9d3e6]">{{ trans_choice('forumwright::groups.members_in_groups', $totalMembers) }}</p></div>
                @if ($canCreate)
                    <a href="{{ route('forumwright.groups.create') }}" class="flex min-h-16 items-center rounded-2xl bg-white px-5 font-extrabold text-[#14254a] no-underline shadow-lg">+ {{ __('forumwright::groups.start_one') }}</a>
                @endif
            </div>
        </div>
    </section>

    <div class="relative mx-auto -mt-12 max-w-6xl">
        @if ($featured)
            <a href="{{ $featured->url() }}" class="group flex flex-wrap overflow-hidden rounded-[22px] bg-fw-surface text-fw-text no-underline shadow-[0_14px_36px_rgba(15,26,46,.16)] transition hover:-translate-y-1 hover:shadow-[0_18px_40px_rgba(15,26,46,.2)] motion-reduce:transition-none motion-reduce:hover:translate-y-0">
                @include('forumwright::groups.partials.cover', ['group' => $featured, 'class' => 'relative min-h-56 flex-[1_1_26rem]'])
                <div class="flex min-w-0 flex-[1_1_24rem] flex-col gap-2.5 p-6">
                    <span class="self-start rounded-full bg-amber-400 px-3 py-1 text-xs font-extrabold tracking-wide text-amber-950 uppercase">★ {{ __('forumwright::groups.featured') }}</span>
                    <div class="flex items-center gap-3.5">
                        @include('forumwright::groups.partials.icon', ['group' => $featured, 'size' => 56, 'ring' => 0])
                        <div class="min-w-0"><h2 class="truncate text-2xl font-extrabold">{{ $featured->name }}</h2><p class="text-sm text-fw-muted">{{ $featured->isPrivate() ? __('forumwright::groups.private') : __('forumwright::groups.public') }}@if ($featured->category) · {{ $featured->category }}@endif</p></div>
                    </div>
                    @if ($featured->tagline)<p class="text-base leading-relaxed text-fw-text">{{ $featured->tagline }}</p>@endif
                    <p class="mt-auto flex flex-wrap items-center gap-x-4 gap-y-2 text-sm">
                        <span><strong>{{ number_format($featured->members_count) }}</strong> {{ trans_choice('forumwright::groups.members', $featured->members_count, ['count' => '']) }}</span>
                        <span>{{ trans_choice('forumwright::groups.posts_today', (int) ($today[$featured->id] ?? 0), ['count' => (int) ($today[$featured->id] ?? 0)]) }}</span>
                        <span class="ms-auto inline-flex min-h-11 items-center rounded-full bg-fw-accent px-5 font-extrabold text-fw-on-accent">{{ __('forumwright::groups.open_group') }}</span>
                    </p>
                </div>
            </a>
        @endif

        <nav aria-label="{{ __('forumwright::groups.groups') }}" class="my-6 flex flex-wrap gap-2">
            @php $chips = ['' => __('forumwright::groups.all')] + $topics->mapWithKeys(fn ($t) => [$t => $t])->all() + ($viewer ? ['mine' => __('forumwright::groups.yours')] : []); @endphp
            @foreach ($chips as $key => $label)
                <a href="{{ route('forumwright.groups', array_filter(['topic' => $key, 'q' => $term])) }}" @if ($topic === $key) aria-current="page" @endif
                   class="inline-flex min-h-10 items-center rounded-full px-4 text-sm font-bold no-underline {{ $topic === $key ? 'bg-fw-text text-fw-surface shadow-[0_6px_16px_rgba(15,26,46,.25)]' : 'bg-fw-surface text-fw-text shadow-sm hover:shadow' }}">{{ $label }}</a>
            @endforeach
        </nav>

        @if ($groups->isEmpty())
            <div class="fw-card p-10 text-center">
                <p class="text-lg font-bold text-fw-text">{{ $term !== '' || $topic !== '' ? __('forumwright::groups.none_match') : __('forumwright::groups.none') }}</p>
                @if ($canCreate)<a href="{{ route('forumwright.groups.create') }}" class="fw-btn fw-btn-primary mt-4">{{ __('forumwright::groups.start_one') }}</a>@endif
            </div>
        @else
            <ul class="grid gap-4 [grid-template-columns:repeat(auto-fill,minmax(min(17rem,100%),1fr))]">
                @foreach ($groups as $g)
                    @php
                        $m = $access->membership($viewer, $g);
                        $n = (int) ($today[$g->id] ?? 0);
                        $w = (int) ($week[$g->id] ?? 0);
                    @endphp
                    <li>
                        <a href="{{ $g->url() }}" class="flex h-full flex-col overflow-hidden rounded-[20px] bg-fw-surface text-fw-text no-underline shadow-[0_6px_20px_rgba(15,26,46,.08)] transition hover:-translate-y-1 hover:shadow-[0_18px_40px_rgba(15,26,46,.18)] motion-reduce:transition-none motion-reduce:hover:translate-y-0">
                            @include('forumwright::groups.partials.cover', ['group' => $g, 'class' => 'relative h-28'])
                            <div class="relative -mt-8 flex flex-1 flex-col gap-2 px-[18px] pb-[18px]">
                                <div class="flex items-end justify-between gap-2">
                                    @include('forumwright::groups.partials.icon', ['group' => $g, 'size' => 58])
                                    <span class="mb-1 rounded-full px-2.5 py-1 text-xs font-extrabold {{ $g->isPrivate() ? 'bg-fw-text text-fw-surface' : 'bg-fw-bg text-fw-text' }}">{{ $g->isPrivate() ? __('forumwright::groups.private') : __('forumwright::groups.public') }}</span>
                                </div>
                                <h2 class="mt-1 text-lg font-extrabold leading-snug">{{ $g->name }}</h2>
                                @if ($g->tagline)<p class="text-sm leading-relaxed text-fw-muted">{{ $g->tagline }}</p>@endif
                                @if ($g->category)<p><span class="rounded-full bg-fw-bg px-2.5 py-0.5 text-xs font-bold text-fw-text">{{ $g->category }}</span></p>@endif
                                <p class="mt-1 flex items-center gap-2 text-[13px]">
                                    <span class="text-fw-text"><strong>{{ number_format($g->members_count) }}</strong> {{ trans_choice('forumwright::groups.members', $g->members_count, ['count' => '']) }}</span>
                                    <span class="ms-auto font-bold {{ $w > 0 ? 'text-fw-ok' : 'text-fw-muted' }}">{{ $w > 0 ? __('forumwright::groups.new_this_week', ['count' => $w]) : trans_choice('forumwright::groups.posts_today', $n, ['count' => $n]) }}</span>
                                </p>
                                <span class="mt-auto flex min-h-[42px] items-center justify-center rounded-xl text-[15px] font-extrabold {{ $m?->state === 'active' ? 'border-[1.5px] border-fw-accent text-fw-accent' : ($m?->state === 'pending' ? 'bg-fw-bg text-fw-muted' : ($g->isPrivate() ? 'bg-fw-text text-fw-surface' : 'bg-fw-accent text-fw-on-accent')) }}">
                                    {{ $m?->state === 'active' ? __('forumwright::groups.joined') : ($m?->state === 'pending' ? __('forumwright::groups.requested') : ($m?->state === 'blocked' ? __('forumwright::groups.open_group') : ($g->isPrivate() ? __('forumwright::groups.ask_to_join') : __('forumwright::groups.open_group')))) }}
                                </span>
                            </div>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
@endsection
