@extends('forumwright::layouts.app', [
    'title' => __('forumwright::courses.courses'),
    'description' => __('forumwright::courses.index_help'),
    'canonical' => route('forumwright.courses'),
    'wide' => true,
])

@section('content')
    <section class="relative -mx-4 -mt-6 overflow-hidden bg-[#0f1a2e] px-4 pt-11 pb-20 text-white">
        <div aria-hidden="true" class="absolute inset-0" style="background: radial-gradient(circle at 14% 18%, rgba(122,162,255,.45) 0, transparent 34%), radial-gradient(circle at 86% 8%, rgba(255,200,87,.30) 0, transparent 30%)"></div>
        <div class="relative mx-auto flex max-w-6xl flex-wrap items-end justify-between gap-6">
            <div class="min-w-0 flex-[1_1_26rem]">
                <p class="text-[13px] font-bold tracking-[.1em] text-[#9fb7ec] uppercase">{{ __('forumwright::courses.courses') }}</p>
                <h1 class="mt-1.5 text-4xl leading-tight font-extrabold text-white">{{ __('forumwright::courses.index_title') }}</h1>
                <p class="mt-2.5 text-[17px] text-[#c9d3e6]">{{ __('forumwright::courses.index_help') }}</p>
            </div>
            @if ($canCreate)
                <a href="{{ route('forumwright.courses.create') }}" class="flex min-h-16 items-center rounded-2xl bg-white px-5 font-extrabold text-[#14254a] no-underline shadow-lg">+ {{ __('forumwright::courses.new_course') }}</a>
            @endif
        </div>
    </section>

    <div class="relative mx-auto -mt-12 flex max-w-6xl flex-col gap-6">
        @if ($drafts->isNotEmpty())
            <section class="fw-card p-4">
                <h2 class="mb-2 font-bold text-fw-text">{{ __('forumwright::courses.your_drafts') }}</h2>
                <ul class="flex flex-wrap gap-2">
                    @foreach ($drafts as $d)
                        <li><a href="{{ route('forumwright.courses.build', $d->slug) }}" class="inline-flex min-h-10 items-center gap-2 rounded-full border border-fw-line px-3.5 text-sm font-semibold text-fw-text no-underline hover:bg-fw-bg"><span class="rounded-full bg-fw-bg px-2 text-[11px] font-extrabold text-fw-muted uppercase">{{ $d->isClosed() ? __('forumwright::courses.closed') : __('forumwright::courses.draft') }}</span>{{ $d->title }}</a></li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($courses->isEmpty())
            <div class="fw-card p-8 text-center">
                <p class="text-lg font-bold text-fw-text">{{ __('forumwright::courses.none_yet') }}</p>
                <p class="mt-1 text-fw-muted">{{ $canCreate ? __('forumwright::courses.none_yet_owner') : __('forumwright::courses.none_yet_member') }}</p>
            </div>
        @else
            <ul class="grid grid-cols-[repeat(auto-fill,minmax(min(18rem,100%),1fr))] gap-5">
                @foreach ($courses as $c)
                    @php $e = $mine[$c->id] ?? null; $pct = $e && $c->lessons_count ? (int) floor(min(100, ($done[$c->id] ?? 0) * 100 / max(1, $c->lessons_count))) : null; @endphp
                    <li class="min-w-0">
                        <a href="{{ $c->url() }}" class="group flex h-full flex-col overflow-hidden rounded-[20px] bg-fw-surface text-fw-text no-underline shadow-[0_10px_30px_rgba(15,26,46,.10)] transition hover:-translate-y-1 hover:shadow-[0_16px_38px_rgba(15,26,46,.18)]">
                            <div class="relative">
                                @include('forumwright::courses.partials.cover', ['course' => $c, 'class' => 'aspect-[16/8] w-full'])
                                @if ($c->isClosed())<span class="absolute start-3 top-3 rounded-full bg-white px-2.5 py-1 text-xs font-extrabold text-[#14213d]">{{ __('forumwright::courses.closed_badge') }}</span>@else<span class="absolute start-3 top-3 rounded-full px-2.5 py-1 text-xs font-extrabold {{ $c->access === 'open' ? 'bg-emerald-400 text-emerald-950' : 'bg-amber-300 text-amber-950' }}">{{ $c->access === 'open' ? __('forumwright::courses.free') : ($c->access === 'group' ? __('forumwright::courses.with_group') : ($c->priceLabel() ?? __('forumwright::courses.paid'))) }}</span>@endif
                            </div>
                            <div class="flex flex-1 flex-col gap-2 p-4">
                                <h2 class="text-lg leading-snug font-extrabold text-fw-text">{{ $c->title }}</h2>
                                @if ($c->pitch)<p class="line-clamp-2 text-sm text-fw-muted">{{ $c->pitch }}</p>@endif
                                <div class="mt-auto flex items-center gap-3 pt-2">
                                    <span class="min-w-0 flex-1 text-[13px] text-fw-muted">{{ trans_choice('forumwright::courses.lessons_count', $c->lessons_count, ['count' => $c->lessons_count]) }} · {{ $c->length() }}</span>
                                    @if ($pct !== null)
                                        @include('forumwright::courses.partials.ring', ['pct' => $pct, 'size' => 44])
                                    @endif
                                </div>
                            </div>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
        <x-forumwright::slot name="courses.after" :viewer="$viewer" />
    </div>
@endsection
