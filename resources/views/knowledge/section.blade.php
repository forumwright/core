@php $name = \Forumwright\Support\HeaderNav::knowledgeName(); @endphp
@extends('forumwright::layouts.app', ['title' => $section->name, 'description' => $section->description, 'canonical' => $section->url(), 'wide' => true, 'noindex' => ! $public])
@push('head')@vite('resources/css/article.css')@endpush

@section('content')
    @include('forumwright::knowledge.partials.crumbs', ['trail' => array_filter([$parent])])
    <div class="mt-4 flex flex-wrap items-start gap-5">
        <section class="fw-card fw-kb-lift min-w-0 flex-[999_1_min(560px,100%)] !rounded-[18px] p-5 sm:p-7">
            <div class="flex flex-wrap items-start gap-4">
                @include('forumwright::knowledge.partials.tile', ['section' => $section])
                <div class="min-w-0 flex-[1_1_14rem]"><h1 class="text-[28px] leading-tight font-extrabold tracking-tight text-fw-text sm:text-[34px]">{{ $section->name }}</h1>@if ($section->description)<p class="mt-1 text-fw-muted">{{ $section->description }}</p>@endif
                    <p class="mt-1.5 text-[13.5px] text-fw-muted">{{ trans_choice('forumwright::knowledge.articles_count', $count, ['count' => number_format($count)]) }}</p></div>
                @if ($writer)<a href="{{ route('forumwright.kb.write', ['section' => $section->slug]) }}" class="fw-btn fw-btn-ghost min-h-11 gap-2 font-bold no-underline">@include('forumwright::knowledge.partials.icon', ['name' => 'edit', 'size' => 18]){{ __('forumwright::knowledge.write') }}</a>@endif
            </div>
            @if ($count === 0)<p class="mt-6 text-fw-muted">{{ __('forumwright::knowledge.empty_section') }}</p>@endif
            @foreach ([$section, ...$inside] as $s)
                @continue(! isset($articles[$s->id]))
                @if ($s->id !== $section->id)<h2 class="mt-7 text-xl font-bold text-fw-text"><a href="{{ $s->url() }}" class="relative after:absolute after:-inset-x-1 after:-inset-y-3 after:content-[''] text-fw-text no-underline transition-colors hover:text-fw-accent">{{ $s->name }}</a></h2>@if ($s->description)<p class="text-[13.5px] text-fw-muted">{{ $s->description }}</p>@endif @endif
                <ul class="mt-4 divide-y divide-fw-line border-t border-fw-line">
                    @foreach ($articles[$s->id] as $a)
                        <li><a href="{{ $a->url() }}" class="flex min-h-14 items-center gap-3 py-3 group text-fw-text no-underline"><span class="min-w-0 flex-1"><b class="block text-[17px] leading-snug font-semibold break-words transition-colors group-hover:text-fw-accent">{{ $a->title }}</b>@if ($a->summary)<span class="mt-0.5 block text-fw-muted">{{ $a->summary }}</span>@endif @if ($a->minutes)<span class="mt-0.5 block text-[13.5px] text-fw-muted sm:hidden">{{ trans_choice('forumwright::knowledge.minutes', $a->minutes, ['count' => $a->minutes]) }}</span>@endif</span>@if ($a->minutes)<span class="shrink-0 text-[13.5px] text-fw-muted max-sm:hidden">{{ trans_choice('forumwright::knowledge.minutes', $a->minutes, ['count' => $a->minutes]) }}</span>@endif<span class="text-fw-muted">@include('forumwright::knowledge.partials.icon', ['name' => 'next', 'size' => 17])</span></a></li>
                    @endforeach
                </ul>
            @endforeach
        </section>
        <aside class="min-w-0 flex-[1_1_270px]">@include('forumwright::knowledge.partials.ask')</aside>
    </div>
@endsection
