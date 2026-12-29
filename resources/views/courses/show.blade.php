@php
    $percent = $outline['percent'];
    $lead = $instructors->first();
    $stranger = app(\Forumwright\Door\Door::class)->outside(); // the community is closed, and this course is sold to people outside: no numbers, no faces
    $nextOpen = $outline['next'];
    $currentModule = $resume?->module_id ?? $nextOpen?->module_id ?? $outline['modules']->first()?->id;
@endphp
@extends('forumwright::layouts.app', [
    'title' => $course->title,
    'description' => $course->pitch ?? __('forumwright::courses.index_help'),
    'canonical' => $course->url(),
    'noindex' => ! $course->isPublished(),
    'wide' => true,
])

@section('content')
    <section class="relative -mx-4 -mt-6 overflow-hidden px-4 pt-12 pb-16 text-white" style="background: radial-gradient(120% 150% at 92% 0%, {{ $course->color }} 0%, #16264d 52%, #0b1530 100%)">
        <div aria-hidden="true" class="absolute -end-28 -top-40 size-[32rem] rounded-full" style="background: radial-gradient(circle, rgba(255,200,87,.22), rgba(255,200,87,0) 65%)"></div>
        <div class="relative mx-auto flex max-w-6xl flex-wrap items-center gap-10">
            <div class="min-w-0 flex-[1_1_30rem]">
                <div class="mb-4 flex flex-wrap items-center gap-2">
                    <span class="rounded-full bg-white/15 px-3 py-1 text-xs font-extrabold tracking-[.06em] uppercase">{{ __('forumwright::courses.course') }}</span>
                    @if ($course->isClosed())
                        <span class="rounded-full bg-white px-3 py-1 text-xs font-extrabold text-[#14213d] uppercase">{{ __('forumwright::courses.closed_badge') }}</span>
                    @elseif (! $course->isPublished())
                        <span class="rounded-full bg-white px-3 py-1 text-xs font-extrabold text-[#14213d] uppercase">{{ __('forumwright::courses.draft') }}</span>
                    @elseif ($access && ! $editor)
                        <span class="rounded-full bg-[#ffc857] px-3 py-1 text-xs font-extrabold text-[#1a1300] uppercase">{{ __('forumwright::courses.enrolled_badge') }}</span>
                    @elseif ($removed)
                    @elseif ($course->access === 'open')
                        <span class="rounded-full bg-[#5be3a0] px-3 py-1 text-xs font-extrabold text-[#06301b] uppercase">{{ __('forumwright::courses.free') }}</span>
                    @elseif ($course->priceLabel() && $sellable)
                        <span class="rounded-full bg-[#ffc857] px-3 py-1 text-xs font-extrabold text-[#1a1300] uppercase">{{ $accessGroup ? __('forumwright::courses.price_or_group', ['price' => $course->priceLabel(), 'group' => $accessGroup->name]) : $course->priceLabel() }}</span>
                    @endif
                </div>
                <h1 class="text-[clamp(2rem,4.5vw,2.9rem)] leading-[1.08] font-extrabold tracking-[-.01em] text-white">{{ $course->title }}</h1>
                @if ($course->pitch)<p class="mt-3.5 max-w-[40rem] text-lg leading-relaxed text-white/85">{{ $course->pitch }}</p>@endif
                <div class="mt-5 flex items-center gap-3 text-sm text-white/85">
                    @if ($lead && ! $stranger)@include('forumwright::partials.avatar', ['user' => $lead, 'size' => 38])@endif
                    <span class="min-w-0">@if ($lead)<b class="text-white">{{ $lead->display_name }}</b> · @endif{{ trans_choice('forumwright::courses.modules_count', $outline['modules']->count(), ['count' => $outline['modules']->count()]) }} · {{ trans_choice('forumwright::courses.lessons_count', $course->lessons_count, ['count' => $course->lessons_count]) }} · {{ $course->length() }}@unless ($stranger) · {{ trans_choice('forumwright::courses.students_count', $course->students_count, ['count' => number_format($course->students_count)]) }}@endunless</span>
                </div>
                <div class="mt-7 flex flex-wrap gap-3">
                    @if ($access && $percent >= 100 && ($first = $outline['modules']->flatMap->lessons->first(fn ($l) => $l->isPublished())))
                        {{-- Quieter than the others: a certificate they can get beside it comes first. --}}
                        <a href="{{ $first->url($course) }}" class="inline-flex min-h-[50px] items-center rounded-full border-[1.5px] border-white/40 px-5 font-bold text-white no-underline hover:bg-white/10">{{ __('forumwright::courses.look_again') }}</a>
                    @elseif ($access && $resume)
                        <a href="{{ $resume->url($course) }}" class="inline-flex min-h-[50px] items-center gap-2.5 rounded-full bg-[#ffc857] px-6 text-base font-extrabold text-[#1a1300] no-underline shadow-[0_12px_28px_-12px_rgba(255,200,87,.9)]">{{ $outline['completed'] > 0 ? __('forumwright::courses.continue', ['lesson' => $resume->title]) : __('forumwright::courses.start') }} <span aria-hidden="true" class="rtl:rotate-180">→</span></a>
                    @elseif ($canEnroll)
                        <form method="POST" action="{{ route('forumwright.courses.enroll', $course->slug) }}">@csrf<button class="inline-flex min-h-[50px] items-center rounded-full bg-[#ffc857] px-6 text-base font-extrabold text-[#1a1300] shadow-[0_12px_28px_-12px_rgba(255,200,87,.9)]">{{ $course->access === 'open' || ! $accessGroup ? __('forumwright::courses.start_free') : __('forumwright::courses.start_with', ['group' => $accessGroup->name]) }}</button></form>
                    @elseif (! $removed && $sellable && $course->priceLabel())
                        <a href="#buy" class="inline-flex min-h-[50px] items-center rounded-full bg-[#ffc857] px-6 text-base font-extrabold text-[#1a1300] no-underline shadow-[0_12px_28px_-12px_rgba(255,200,87,.9)]">{{ request()->query('code') ? __('forumwright::courses.get_it') : __('forumwright::courses.get_for', ['price' => $course->priceLabel()]) }}</a>
                    @elseif (! $viewer)
                        <a href="{{ route('login') }}" class="inline-flex min-h-[50px] items-center rounded-full bg-[#ffc857] px-6 text-base font-extrabold text-[#1a1300] no-underline">{{ __('forumwright::courses.sign_in_to_start') }}</a>
                    @endif
                    @php $preview = $outline['modules']->flatMap->lessons->first(fn ($l) => $l->preview && $l->isPublished()); @endphp
                    @if (! $access && $preview)
                        <a href="{{ $preview->url($course) }}" class="inline-flex min-h-[50px] items-center rounded-full border-[1.5px] border-white/40 px-5 font-bold text-white no-underline hover:bg-white/10">{{ __('forumwright::courses.watch_preview') }}</a>
                    @endif
                    @if ($editor)
                        <a href="{{ route('forumwright.courses.build', $course->slug) }}" class="inline-flex min-h-[50px] items-center rounded-full border-[1.5px] border-white/40 px-5 font-bold text-white no-underline hover:bg-white/10">{{ __('forumwright::courses.edit_course') }}</a>
                    @endif
                </div>
            </div>
            @if ($access)
                <div class="flex-none rounded-3xl border border-white/15 bg-white/[.08] p-6 text-center">
                    @include('forumwright::courses.partials.ring', ['pct' => $percent, 'size' => 160, 'dark' => true, 'sub' => trans_choice('forumwright::courses.of_lessons', $outline['required'], ['done' => $outline['completed'], 'all' => $outline['required']])])
                    @php $soon = collect($outline['state'])->filter(fn ($s) => ! $s['open'] && $s['opens_at'])->sortBy(fn ($s) => $s['opens_at'])->first(); @endphp
                    @if ($percent >= 100 || $enrollment?->completed_at)
                        <p class="mt-3 text-sm font-bold text-[#5be3a0]">{{ __('forumwright::courses.finished') }}</p>
                    @elseif ($soon)
                        <p class="mt-3 text-[13px] text-white/80">{!! __('forumwright::courses.next_opens', ['when' => '<b class="text-[#ffc857]">'.e($soon['opens_at']->diffForHumans()).'</b>']) !!}</p>
                    @endif
                    <x-forumwright::slot name="course.finished" :course="$course" />
                </div>
            @elseif (! $removed)
                <x-forumwright::slot name="course.band" :course="$course" :viewer="$viewer" />
            @endif
        </div>
    </section>

    @if (session('status'))<p class="fw-status mx-auto mt-5 max-w-6xl" role="status">{{ session('status') }}</p>@endif
    @if ($removed)
        <div class="mx-auto mt-5 max-w-6xl rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-100">
            <p><b>{{ __('forumwright::courses.removed_title') }}</b> {{ __('forumwright::courses.removed_help') }}</p>
            @if ($ask)<p class="mt-1"><a href="{{ route('forumwright.messages.new', ['to' => $ask->handle]) }}" class="inline-flex min-h-11 items-center font-bold text-amber-950 underline dark:text-amber-100">{{ __('forumwright::courses.removed_ask', ['name' => $ask->display_name]) }}</a></p>@endif
        </div>
    @endif
    @if ($course->isClosed() && ! $editor)<p class="mx-auto mt-5 max-w-6xl rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-100">{{ __('forumwright::courses.closed_student') }}</p>@endif

    <div class="mx-auto mt-8 flex max-w-6xl flex-wrap items-start gap-8">
        <main class="flex min-w-0 flex-[999_1_34rem] flex-col gap-4">
            <h2 class="mb-1 text-2xl font-extrabold text-fw-text">{{ __('forumwright::courses.inside') }}</h2>
            @forelse ($outline['modules'] as $mi => $m)
                @php
                    $st = $outline['state'][$m->id];
                    $lessons = $m->lessons;
                    $req = $lessons->filter(fn ($l) => $l->isPublished() && $l->required);
                    $doneHere = $req->filter(fn ($l) => isset($outline['done'][$l->id]))->count();
                    $complete = $access && $req->isNotEmpty() && $doneHere === $req->count();
                    $isCurrent = $m->id === $currentModule;
                @endphp
                @if (! $st['open'])
                    <div class="flex flex-wrap items-center gap-4 rounded-[18px] border border-dashed border-fw-line bg-fw-bg px-5 py-4">
                        <span class="grid size-9 place-items-center rounded-xl bg-fw-surface text-fw-muted"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg></span>
                        <div class="min-w-0 flex-1"><p class="font-bold text-fw-text">{{ $mi + 1 }} · {{ $m->title }}</p><p class="text-[13px] text-fw-muted">{{ trans_choice('forumwright::courses.lessons_count', $lessons->count(), ['count' => $lessons->count()]) }} · {{ (int) $lessons->sum('minutes') }} min</p></div>
                        @if ($st['opens_at'])
                            <span class="rounded-full bg-amber-100 px-3 py-1.5 text-xs font-extrabold text-amber-900 dark:bg-amber-900/40 dark:text-amber-200">{{ $m->unlock === 'days' ? __('forumwright::courses.opens_days', ['date' => $st['opens_at']->isoFormat('MMM D'), 'days' => $m->unlock_days]) : __('forumwright::courses.opens_on', ['date' => $st['opens_at']->isoFormat('MMM D')]) }}</span>
                        @elseif ($st['after'])
                            <span class="rounded-full bg-fw-surface px-3 py-1.5 text-xs font-extrabold text-fw-text">{{ __('forumwright::courses.opens_after', ['module' => $st['after']]) }}</span>
                        @elseif ($m->unlock === 'days')
                            <span class="rounded-full bg-amber-100 px-3 py-1.5 text-xs font-extrabold text-amber-900 dark:bg-amber-900/40 dark:text-amber-200">{{ trans_choice('forumwright::courses.opens_days_after_joining', (int) $m->unlock_days, ['count' => $m->unlock_days]) }}</span>
                        @endif
                    </div>
                @else
                    <details @if ($isCurrent || ! $access) open @endif class="group rounded-[18px] bg-fw-surface {{ $isCurrent && $access && ! $complete ? 'border-2 border-fw-accent shadow-[0_14px_34px_-20px_rgba(43,89,195,.6)]' : 'border border-fw-line' }}">
                        <summary class="flex cursor-pointer list-none items-center gap-4 px-5 py-4 [&::-webkit-details-marker]:hidden">
                            @if ($complete)
                                <span class="grid size-9 place-items-center rounded-xl bg-emerald-100 font-black text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-200" aria-hidden="true">✓</span>
                            @else
                                <span class="grid size-9 place-items-center rounded-xl bg-fw-accent-soft font-extrabold text-fw-accent" aria-hidden="true">{{ $mi + 1 }}</span>
                            @endif
                            <span class="min-w-0 flex-1"><span class="block font-bold text-fw-text">{{ $mi + 1 }} · {{ $m->title }}</span><span class="block text-[13px] text-fw-muted">{{ trans_choice('forumwright::courses.lessons_count', $lessons->count(), ['count' => $lessons->count()]) }} · {{ (int) $lessons->sum('minutes') }} min</span></span>
                            <span class="text-[13px] font-bold {{ $complete ? 'text-emerald-700 dark:text-emerald-300' : 'text-fw-accent' }}">{{ $complete ? __('forumwright::courses.done') : ($access ? __('forumwright::courses.done_of', ['done' => $doneHere, 'all' => $req->count()]) : '') }}</span>
                            <svg class="text-fw-muted transition group-open:rotate-180" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                        </summary>
                        <ol class="m-0 list-none border-t border-fw-line px-2.5 pt-2 pb-3">
                            @foreach ($lessons as $l)
                                @php $isDone = isset($outline['done'][$l->id]); $isNow = $access && $nextOpen?->id === $l->id; $canOpen = $access || $l->preview; @endphp
                                <li>
                                    <a @if ($canOpen) href="{{ $l->url($course) }}" @endif class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-[15px] no-underline {{ $isNow ? 'bg-fw-accent-soft font-bold text-fw-text' : 'text-fw-text' }} {{ $canOpen ? 'hover:bg-fw-bg' : 'cursor-default' }}">
                                        @if ($isDone)
                                            <span class="grid size-[22px] flex-none place-items-center rounded-full bg-emerald-600 text-[11px] font-black text-white"><span aria-hidden="true">✓</span><span class="sr-only">{{ __('forumwright::courses.done') }}</span></span>
                                        @elseif ($isNow)
                                            <span class="grid size-[22px] flex-none place-items-center rounded-full bg-fw-accent text-[10px] text-fw-on-accent" aria-hidden="true">▶</span>
                                        @else
                                            <span class="size-[22px] flex-none rounded-full border-2 border-fw-line" aria-hidden="true"></span>
                                        @endif
                                        <span class="min-w-0 flex-1">{{ $l->title }}@if (! $l->isPublished()) <span class="ms-1 rounded-full bg-fw-bg px-2 text-[11px] font-extrabold text-fw-muted uppercase">{{ __('forumwright::courses.draft') }}</span>@endif</span>
                                        @if ($l->preview && ! $access)<span class="rounded-full bg-amber-100 px-2.5 py-0.5 text-[11px] font-extrabold text-amber-900 dark:bg-amber-900/40 dark:text-amber-200">{{ __('forumwright::courses.free_preview') }}</span>@endif
                                        @if ($l->minutes)<span class="text-[13px] text-fw-muted">{{ $l->minutes }} min</span>@endif
                                    </a>
                                </li>
                            @endforeach
                        </ol>
                    </details>
                @endif
            @empty
                <p class="fw-card p-6 text-fw-muted">{{ __('forumwright::courses.no_lessons_yet') }}</p>
            @endforelse
        </main>

        <aside class="flex min-w-0 flex-[1_1_20rem] flex-col gap-4 lg:max-w-[24rem]">
            @if ($access && ! $editor && $enrollment)
                <section class="fw-card p-5">
                    <p class="flex items-center gap-2.5 font-bold text-fw-text"><span class="size-2.5 rounded-full bg-emerald-500" aria-hidden="true"></span>{{ __('forumwright::courses.you_are_enrolled') }}</p>
                    <p class="mt-1.5 text-sm text-fw-muted">{{ __('forumwright::courses.enrolled_since', ['date' => \Forumwright\Members\Zones::reader($enrollment->enrolled_at)->isoFormat('MMM D')]) }}</p>
                    <div class="mt-4 grid grid-cols-3 gap-2.5 text-center">
                        <div class="rounded-2xl bg-fw-bg px-1.5 py-3"><p class="text-xl font-extrabold text-fw-text">{{ $outline['completed'] }}</p><p class="text-[11px] text-fw-muted">{{ __('forumwright::courses.stat_done') }}</p></div>
                        <div class="rounded-2xl bg-fw-bg px-1.5 py-3"><p class="text-xl font-extrabold text-fw-text">{{ $stats['watched'] }}</p><p class="text-[11px] text-fw-muted">{{ __('forumwright::courses.stat_watched') }}</p></div>
                        @if ($stats['streak'] > 0)
                            <div class="rounded-2xl bg-amber-50 px-1.5 py-3 dark:bg-amber-900/30"><p class="text-xl font-extrabold text-amber-900 dark:text-amber-200">{{ trans_choice('forumwright::courses.days', $stats['streak'], ['count' => $stats['streak']]) }}</p><p class="text-[11px] text-amber-900 dark:text-amber-200">{{ __('forumwright::courses.stat_streak') }}</p></div>
                        @else
                            <div class="grid place-items-center rounded-2xl bg-amber-50 px-1.5 py-3 dark:bg-amber-900/30"><p class="text-[13px] leading-tight font-extrabold text-amber-900 dark:text-amber-200">{{ __('forumwright::courses.start_streak') }}</p></div>
                        @endif
                    </div>
                </section>
            @elseif (! $access && ! $editor && ! $removed)
                <section class="fw-card p-5 shadow-[0_18px_40px_-24px_rgba(13,27,61,.45)]">
                    @if ($course->access === 'open')
                        <p class="text-3xl font-extrabold text-fw-text">{{ __('forumwright::courses.free') }}</p>
                        <p class="mt-1 text-sm text-fw-muted">{{ __('forumwright::courses.free_help') }}</p>
                        @if ($canEnroll)
                            <form method="POST" action="{{ route('forumwright.courses.enroll', $course->slug) }}" class="mt-4">@csrf<button class="fw-btn fw-btn-primary w-full">{{ __('forumwright::courses.start_free') }}</button></form>
                        @elseif (! $viewer)
                            <a href="{{ route('login') }}" class="fw-btn fw-btn-primary mt-4 w-full no-underline">{{ __('forumwright::courses.sign_in_to_start') }}</a>
                        @endif
                    @elseif ($course->access === 'paid' && $sellable)
                        <div id="buy" class="scroll-mt-24"><x-forumwright::slot name="course.buy" :course="$course" :viewer="$viewer" :group="$accessGroup" :canEnroll="$canEnroll" /></div>
                    @elseif ($accessGroup)
                        <p class="text-lg font-extrabold text-fw-text">{{ __('forumwright::courses.included_with', ['group' => $accessGroup->name]) }}</p>
                        <p class="mt-1 text-sm text-fw-muted">{{ __('forumwright::courses.included_help') }}</p>
                        @if ($canEnroll)
                            <form method="POST" action="{{ route('forumwright.courses.enroll', $course->slug) }}" class="mt-4">@csrf<button class="fw-btn fw-btn-primary w-full">{{ __('forumwright::courses.start') }}</button></form>
                        @else
                            <a href="{{ $accessGroup->url() }}" class="fw-btn fw-btn-primary mt-4 w-full no-underline">{{ __('forumwright::courses.join_group', ['group' => $accessGroup->name]) }}</a>
                        @endif
                    @else
                        <p class="text-lg font-extrabold text-fw-text">{{ __('forumwright::courses.not_open_yet') }}</p>
                    @endif
                </section>
            @endif

            @if (! empty($course->outcomes))
                <section class="fw-card p-5">
                    <h2 class="mb-3 font-bold text-fw-text">{{ __('forumwright::courses.you_will_learn') }}</h2>
                    <ul class="grid gap-2.5 text-sm leading-relaxed text-fw-text">
                        @foreach ($course->outcomes as $o)<li class="flex gap-2.5"><span class="font-black text-emerald-600" aria-hidden="true">✓</span><span>{{ $o }}</span></li>@endforeach
                    </ul>
                </section>
            @endif

            @if ($course->description)
                <section class="fw-card p-5">
                    <h2 class="mb-2 font-bold text-fw-text">{{ __('forumwright::courses.about') }}</h2>
                    <div class="fw-prose text-sm leading-relaxed text-fw-text">{{ \Forumwright\Content\RichText::render($course->description) }}</div>
                </section>
            @endif

            @if ($talk->isNotEmpty())
                <section class="fw-card p-5">
                    <h2 class="mb-3 font-bold text-fw-text">{{ __('forumwright::courses.lately') }}</h2>
                    <ul class="grid gap-3 text-sm">
                        @foreach ($talk as $r)
                            <li class="flex gap-2.5">
                                @if ($r->author)@include('forumwright::partials.avatar', ['user' => $r->author, 'size' => 28])@endif
                                <span class="min-w-0">{{ \Forumwright\View\Names::open($r->author, $r->via) }}<b class="text-fw-text">{{ $r->author?->display_name ?? __('forumwright::members.deleted_member') }}</b>{{ \Forumwright\View\Names::beside($r->author, $r->via) }} <span class="text-fw-muted">{{ __('forumwright::courses.on_lesson', ['lesson' => $r->lesson_title]) }}</span><span class="line-clamp-2 text-fw-text">{{ \Illuminate\Support\Str::limit(strip_tags((string) $r->body), 140) }}</span></span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </aside>
    </div>
@endsection
