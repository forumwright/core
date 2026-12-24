@php
    $name = \Forumwright\Support\HeaderNav::knowledgeName();
    $hue = fn (string $c): string => ['#2b59c3' => '#6b94ff', '#0e7490' => '#33bfdd', '#b45309' => '#ffab45', '#15703c' => '#4fd48a', '#6d3fc0' => '#b18cff', '#475569' => '#a8b5c9', '#be3a6b' => '#ff7fa8', '#a8324a' => '#ff8f8f'][$c] ?? 'color-mix(in srgb, '.$c.' 60%, #fff)'; // the section's colour, bright enough for the dark ring
@endphp
@extends('forumwright::layouts.app', ['title' => $name, 'description' => __('forumwright::knowledge.home_help'), 'canonical' => route('forumwright.kb'), 'wide' => true, 'noindex' => $q !== ''])
@push('head')@vite('resources/css/article.css')@endpush

@section('content')
    <section class="fw-kb-hero fw-kb-full relative -mt-6 pt-7 pb-20 text-white sm:pt-12 sm:pb-32">
        <div class="relative mx-auto flex max-w-7xl items-start gap-10">
            <div class="min-w-0 flex-1">
                <p class="text-xs font-bold tracking-[.09em] text-[#a9c0f5] uppercase">{{ $name }}</p>
                <h1 class="mt-1.5 text-[32px] leading-[1.12] font-extrabold tracking-tight text-white sm:text-[42px]">{{ __('forumwright::knowledge.home_title') }}</h1>
                <p class="mt-2 text-lg text-[#c9d4e8] max-sm:hidden">{{ __('forumwright::knowledge.home_help') }}</p>
                <div class="relative z-10 mt-5 max-w-[660px]" data-fw-kb-search="{{ route('forumwright.kb.suggest') }}" data-none="{{ __('forumwright::knowledge.none') }}" data-none-help="{{ __('forumwright::knowledge.none_help') }}">
                    <form action="{{ route('forumwright.kb') }}" role="search" class="flex items-center gap-3 rounded-full bg-white py-1.5 ps-5 pe-2 text-[#1c2330] shadow-[0_18px_40px_-14px_rgba(0,0,0,.6)] focus-within:outline-3 focus-within:outline-offset-2 focus-within:outline-white">
                        @include('forumwright::knowledge.partials.icon', ['name' => 'search', 'size' => 22])
                        <label for="kb-q" class="sr-only">{{ __('forumwright::knowledge.search_label') }}</label>
                        <input id="kb-q" name="q" type="search" value="{{ $q }}" maxlength="100" autocomplete="off" placeholder="{{ __('forumwright::knowledge.search_placeholder') }}" class="min-h-12 min-w-0 flex-1 border-0 bg-transparent text-lg text-[#1c2330] outline-none placeholder:text-[#5a6474]">
                        <button type="submit" class="fw-btn fw-btn-primary min-h-11 px-4 sm:px-5"><span class="max-sm:sr-only">{{ __('forumwright::knowledge.search') }}</span><span class="sm:hidden">@include('forumwright::knowledge.partials.icon', ['name' => 'next'])</span></button>
                    </form>
                    <div data-fw-kb-hits hidden role="status" class="fw-card absolute inset-x-0 top-[72px] !rounded-[18px] p-2 shadow-[0_26px_50px_-16px_rgba(0,0,0,.5)]"></div>
                </div>
                @if ($words !== [])
                    <div class="mt-4 flex flex-wrap items-center gap-2">
                        <span class="text-[13.5px] text-[#c9d4e8]">{{ __('forumwright::knowledge.often') }}</span>
                        @foreach ($words as $w)<a href="{{ route('forumwright.kb', ['q' => $w]) }}" data-fw-kb-word class="inline-flex min-h-11 items-center rounded-full bg-white/15 px-4 text-sm font-semibold text-white no-underline hover:bg-white/25">{{ $w }}</a>@endforeach
                    </div>
                @endif
            </div>
            @if ($total > 0)
                @php $c = 2 * M_PI * 46; $at = 0; $gap = $sections->count() > 1 ? 3 : 0; @endphp
                <div class="relative size-[168px] shrink-0 max-md:hidden">
                    <svg width="168" height="168" viewBox="0 0 112 112" aria-hidden="true">
                        <circle cx="56" cy="56" r="46" fill="#0f1a2e" stroke="rgba(255,255,255,.12)" stroke-width="13"/>
                        @foreach ($sections as $s)
                            @php $len = (int) $first[$s->id]->first()->total / $total * $c; @endphp
                            <circle cx="56" cy="56" r="46" fill="none" style="stroke: {{ $hue($s->color) }}" stroke-width="13" stroke-dasharray="{{ round(max(1, $len - $gap), 1) }} {{ round($c, 1) }}" stroke-dashoffset="{{ round(-$at, 1) }}" transform="rotate(-90 56 56)"/>
                            @php $at += $len; @endphp
                        @endforeach
                    </svg>
                    <p class="absolute inset-0 grid place-content-center text-center"><b class="text-3xl leading-none text-white">{{ number_format($total) }}</b><span class="text-[13.5px] text-[#c9d4e8]">{{ trans_choice('forumwright::knowledge.articles_word', $total) }}</span></p>
                </div>
            @endif
        </div>
    </section>

    <div class="relative mx-auto -mt-12 flex max-w-7xl flex-wrap items-start gap-5 sm:-mt-20">
        <div class="min-w-0 flex-[999_1_min(600px,100%)]">
            @if ($found !== null)
                <section class="fw-card fw-kb-lift !rounded-[18px] p-5" aria-labelledby="kb-found">
                    <h2 id="kb-found" class="text-[19px] font-bold text-fw-text">{{ $found->isEmpty() ? __('forumwright::knowledge.none') : trans_choice('forumwright::knowledge.found', $found->count(), ['count' => $found->count(), 'words' => $corrected ?? $q]) }}</h2>
                    @if ($corrected !== null)<a href="{{ route('forumwright.kb', ['q' => $q, 'exact' => 1]) }}" class="inline-flex min-h-11 items-center font-semibold underline">{{ __('forumwright::search.instead', ['q' => $q]) }}</a>@endif
                    @if ($found->isEmpty())<p class="mt-1 text-fw-muted">{{ __('forumwright::knowledge.none_help') }}</p>@endif
                    <ul class="mt-2 divide-y divide-fw-line">
                        @foreach ($found as $a)
                            <li><a href="{{ $a->url() }}" class="flex items-start gap-3.5 py-3.5 group text-fw-text no-underline">@include('forumwright::knowledge.partials.tile', ['section' => $all[$a->section_id]])<span class="min-w-0"><b class="block text-[17px] leading-snug transition-colors group-hover:text-fw-accent">{{ $a->title }}</b>@if ($a->summary)<span class="mt-0.5 block text-fw-muted">{{ $a->summary }}</span>@endif<span class="mt-1 block text-[13.5px] font-semibold text-fw-muted">{{ $all[$a->section_id]->name }}</span></span></a></li>
                        @endforeach
                    </ul>
                    <a href="{{ route('forumwright.kb') }}" class="mt-2 inline-flex min-h-11 items-center font-bold text-fw-accent">{{ __('forumwright::knowledge.all_sections') }}</a>
                </section>
            @elseif ($sections->isEmpty())
                <section class="fw-card fw-kb-lift !rounded-[18px] p-8 text-center">
                    <span class="mx-auto grid size-14 place-items-center rounded-2xl bg-fw-accent-soft text-fw-accent">@include('forumwright::knowledge.partials.icon', ['name' => 'book', 'size' => 28])</span>
                    <h2 class="mt-4 text-xl font-extrabold text-fw-text">{{ __('forumwright::knowledge.empty') }}</h2>
                    <p class="mx-auto mt-1.5 max-w-md text-fw-muted">{{ __($writer ? 'forumwright::knowledge.empty_writer' : 'forumwright::knowledge.empty_reader') }}</p>
                    @if ($writer)<a href="{{ route('forumwright.kb.write') }}" class="fw-btn fw-btn-primary mt-4 min-h-11 font-bold no-underline">{{ __('forumwright::knowledge.write') }}</a>@endif
                </section>
            @else
                <div class="grid grid-cols-[repeat(auto-fit,minmax(min(330px,100%),1fr))] items-start gap-5">
                    @foreach ($sections as $s)
                        @php $rows = $first[$s->id]; $total1 = (int) $rows->first()->total; $only = $closed[$s->id] ?? null; @endphp
                        <section class="fw-card !rounded-[18px] px-5 pt-5 pb-3 {{ $only ? '!border-dashed' : 'fw-kb-lift' }}">
                            <div class="flex items-start gap-3.5">
                                @include('forumwright::knowledge.partials.tile', ['section' => $s])
                                <div class="min-w-0 flex-1">
                                    <h2 class="flex flex-wrap items-center gap-x-2.5 gap-y-1 text-[19px] leading-tight font-bold"><a href="{{ $s->url() }}" class="relative after:absolute after:-inset-x-1 after:-inset-y-3 after:content-[''] text-fw-text no-underline transition-colors hover:text-fw-accent">{{ $s->name }}</a>@if ($only)<span class="fw-kb-pill">{{ __('forumwright::knowledge.'.$only.'_only') }}</span>@endif</h2>
                                    @if ($s->description)<p class="mt-0.5 text-[13.5px] text-fw-muted">{{ $s->description }}</p>@endif
                                </div>
                            </div>
                            <ul class="-mx-2 mt-3">
                                @foreach ($rows as $a)
                                    <li><a href="{{ \Forumwright\Models\KbArticle::address((int) $a->id, $a->title) }}" class="flex min-h-11 items-center gap-2.5 rounded-[11px] px-2 py-1 font-semibold text-fw-text no-underline hover:bg-fw-bg"><span class="text-fw-muted">@include('forumwright::knowledge.partials.icon', ['name' => 'next', 'size' => 15])</span><span class="min-w-0 flex-1 break-words">{{ $a->title }}</span></a></li>
                                @endforeach
                            </ul>
                            @if ($total1 > $rows->count())<a href="{{ $s->url() }}" class="mt-1.5 flex min-h-11 items-center border-t border-fw-line font-bold text-fw-accent no-underline transition-colors hover:text-fw-text">{{ __('forumwright::knowledge.all_articles', ['count' => number_format($total1)]) }}</a>@endif
                        </section>
                    @endforeach
                </div>
            @endif
        </div>
        <aside class="grid min-w-0 flex-[1_1_290px] gap-5">
            @if ($writer)
                <section class="fw-card !rounded-[18px] p-5">
                    <a href="{{ route('forumwright.kb.write') }}" class="fw-btn fw-btn-primary min-h-11 w-full justify-center gap-2 font-bold no-underline">@include('forumwright::knowledge.partials.icon', ['name' => 'edit', 'size' => 18]){{ __('forumwright::knowledge.write') }}</a>
                    @if ($drafts->isNotEmpty())
                        <h2 class="mt-4 text-[17px] font-bold text-fw-text">{{ __('forumwright::knowledge.your_drafts') }}</h2>
                        <ul class="mt-1">@foreach ($drafts as $d)<li><a href="{{ route('forumwright.kb.edit', $d->id) }}" class="block py-2 group text-fw-text no-underline"><b class="block leading-snug font-semibold transition-colors group-hover:text-fw-accent">{{ $d->title ?: __('forumwright::knowledge.untitled') }}</b><span class="text-[13.5px] text-fw-muted">{{ __('forumwright::knowledge.saved', ['when' => \Forumwright\Models\KbArticle::ago($d->draft_at)]) }}</span></a></li>@endforeach</ul>
                    @endif
                </section>
            @endif
            @if ($path !== null)
                <section class="fw-kb-path rounded-[18px] p-5 text-white" data-fw-kb-path data-some="{{ __('forumwright::knowledge.path_done') }}">
                    <p class="text-xs font-bold tracking-[.09em] text-[#a9c0f5] uppercase">{{ __('forumwright::knowledge.new_here') }}</p>
                    <h2 class="mt-1 text-xl font-bold text-white">{{ $path['title'] }}</h2>
                    <ol class="mt-3.5 grid gap-1">
                        @foreach ($path['articles'] as $i => $a)<li><a href="{{ $a->url() }}" data-fw-kb-step="{{ $a->id }}" class="flex min-h-11 items-center gap-3 font-semibold group text-white no-underline"><span class="fw-kb-num">{{ $i + 1 }}</span><span class="min-w-0 flex-1 break-words transition-colors group-hover:text-[#a9c0f5]">{{ $a->title }}</span><span class="sr-only" data-done hidden>{{ __('forumwright::knowledge.done') }}</span></a></li>@endforeach
                    </ol>
                    <div class="mt-3.5 h-2 overflow-hidden rounded-full bg-white/15"><i data-bar class="block h-full w-0 rounded-full bg-[#4fd48a]"></i></div>
                    <p data-said class="mt-2 text-[13.5px] text-[#c9d4e8]">{{ __('forumwright::knowledge.path_help') }}</p>
                </section>
            @endif
            @if ($recent->isNotEmpty())
                <section class="fw-card !rounded-[18px] px-5 py-4">
                    <h2 class="text-[17px] font-bold text-fw-text">{{ __('forumwright::knowledge.just_updated') }}</h2>
                    <ul class="mt-1.5">@foreach ($recent as $a)<li><a href="{{ $a->url() }}" class="flex items-start gap-3 py-2 group text-fw-text no-underline"><span aria-hidden="true" class="mt-[7px] size-2.5 shrink-0 rounded-full" style="background: {{ $all[$a->section_id]->color }}"></span><span class="min-w-0"><b class="block leading-snug font-semibold break-words transition-colors group-hover:text-fw-accent">{{ $a->title }}</b><span class="text-[13.5px] text-fw-muted">{{ \Forumwright\Models\KbArticle::ago($a->changed_at) }}</span></span></a></li>@endforeach</ul>
                </section>
            @endif
            @include('forumwright::knowledge.partials.ask')
        </aside>
    </div>
    <x-forumwright::slot name="knowledge.home.after" />
@endsection
