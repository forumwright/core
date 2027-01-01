@php
    $percent = $outline['percent'];
    $moduleIndex = $outline['modules']->search(fn ($m) => $m->id === $lesson->module_id);
    $module = $outline['modules'][$moduleIndex] ?? null;
    $inModule = $module ? $module->lessons->filter(fn ($l) => $editor || $l->isPublished())->values() : collect();
    $position = $inModule->search(fn ($l) => $l->id === $lesson->id);
@endphp
@extends('forumwright::layouts.app', [
    'title' => $lesson->title.' · '.$course->title,
    'description' => $course->pitch ?? $course->title,
    'canonical' => $lesson->url($course),
    'noindex' => ! $lesson->preview || ! $course->isPublished(),
    'wide' => true,
])

@section('content')
<div class="-mx-4 -mt-6 flex flex-wrap items-stretch lg:min-h-[calc(100dvh-4rem)]">
    {{-- The outline: a side column on wide screens, a drawer on phones. --}}
    <details open data-fw-outline class="w-full flex-none bg-[#0f1a33] text-[#e6eaf1] lg:w-80">
        <summary class="flex min-h-14 cursor-pointer list-none items-center gap-3 px-4 lg:hidden [&::-webkit-details-marker]:hidden">
            <span class="grid size-11 place-items-center rounded-xl bg-white/10" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M4 6h16M4 12h16M4 18h10"/></svg></span>
            <span class="min-w-0 flex-1"><span class="block text-xs font-semibold text-[#9fb6ff]">{{ __('forumwright::courses.module_lesson', ['module' => ($moduleIndex !== false ? $moduleIndex + 1 : 1), 'n' => ($position !== false ? $position + 1 : 1), 'of' => max(1, $inModule->count())]) }}</span><span class="block truncate text-sm font-bold">{{ __('forumwright::courses.outline') }}</span></span>
            @include('forumwright::courses.partials.ring', ['pct' => $percent, 'size' => 40, 'dark' => true, 'label' => (string) $percent])
            <x-forumwright::slot name="lesson.bar" :viewer="$viewer" />
        </summary>
        <div class="border-b border-white/10 px-5 pt-5 pb-4">
            <a href="{{ $course->url() }}" class="text-[13px] font-semibold text-[#9fb6ff] no-underline hover:text-white"><span aria-hidden="true" class="inline-block rtl:rotate-180">←</span> {{ __('forumwright::courses.overview') }}</a>
            <p class="mt-2.5 text-[19px] leading-snug font-bold text-white">{{ $course->title }}</p>
            @if ($access)
                <div class="mt-3.5 flex items-center gap-2.5">
                    <div class="h-2 flex-1 overflow-hidden rounded-full bg-white/10"><div class="h-full rounded-full bg-[#5be3a0]" style="inline-size: {{ $percent }}%"></div></div>
                    <bdi dir="ltr" class="text-[13px] font-bold text-[#5be3a0]">{{ $outline['completed'] }} / {{ $outline['required'] }}</bdi>
                </div>
            @endif
        </div>
        <x-forumwright::slot name="lesson.outline.top" :viewer="$viewer" />
        <nav aria-label="{{ __('forumwright::courses.outline') }}" class="flex flex-col gap-0.5 px-3 py-3 text-sm">
            @foreach ($outline['modules'] as $mi => $m)
                @php $st = $outline['state'][$m->id]; @endphp
                <p class="flex items-center gap-2 px-2.5 pt-3.5 pb-1.5 text-[11px] font-extrabold tracking-[.08em] text-[#8a97ad] uppercase">{{ $mi + 1 }} · {{ $m->title }}
                    @if (! $st['open'])<span class="ms-auto rounded-full bg-[#ffc857]/15 px-2 py-0.5 tracking-normal text-[#ffc857] normal-case">{{ $st['opens_at'] ? $st['opens_at']->isoFormat('MMM D') : __('forumwright::courses.locked') }}</span>@endif
                </p>
                @if ($st['open'] || $access === false)
                    @foreach ($m->lessons->filter(fn ($l) => $editor || $l->isPublished()) as $l)
                        @php $isDone = isset($outline['done'][$l->id]); $here = $l->id === $lesson->id; $open = ($access && $st['open']) || $l->preview; @endphp
                        <a @if ($open) href="{{ $l->url($course) }}" @endif @if ($here) aria-current="page" @endif
                           class="flex items-center gap-2.5 rounded-[10px] px-2.5 py-2 no-underline {{ $here ? 'bg-[#5be3a0]/12 font-bold text-white shadow-[inset_3px_0_0_#5be3a0] rtl:shadow-[inset_-3px_0_0_#5be3a0]' : ($open ? 'text-[#c7cfdc] hover:bg-white/5' : 'cursor-default text-[#6b778c]') }}">
                            @if ($isDone)
                                <span class="grid size-[18px] flex-none place-items-center rounded-full bg-emerald-600 text-[10px] font-black text-white" aria-hidden="true">✓</span>
                            @else
                                <span class="size-[18px] flex-none rounded-full border-2 {{ $here ? 'border-[#5be3a0]' : 'border-[#44506a]' }}" aria-hidden="true"></span>
                            @endif
                            <span class="min-w-0 flex-1">{{ $l->title }}</span>
                            @if ($l->minutes)<span class="text-xs text-[#8a97ad]">{{ $l->minutes }} min</span>@endif
                        </a>
                    @endforeach
                @endif
            @endforeach
        </nav>
    </details>

    <div class="flex min-w-0 flex-[999_1_32rem] flex-col gap-6 px-4 pt-6 pb-28 sm:px-8 lg:px-11 lg:pt-8">
        @if (session('status'))<p class="fw-status" role="status">{{ session('status') }}</p>@endif

        @if ($embed)
            <div class="relative aspect-video overflow-hidden rounded-[20px] bg-[#0b1220] shadow-[0_24px_50px_-28px_rgba(13,27,61,.8)]">
                <iframe src="{{ $embed }}" title="{{ $lesson->title }}" class="absolute inset-0 size-full" allow="fullscreen; picture-in-picture; encrypted-media" allowfullscreen loading="lazy" referrerpolicy="strict-origin-when-cross-origin"></iframe>
            </div>
        @elseif ($lesson->video_kind === 'upload' && $lesson->video_path)
            <div class="overflow-hidden rounded-[20px] bg-[#0b1220] shadow-[0_24px_50px_-28px_rgba(13,27,61,.8)]">
                <video controls preload="metadata" playsinline class="block aspect-video w-full"
                       src="{{ route('forumwright.courses.video', ['course' => $course->slug, 'lesson' => $lesson->id]) }}"
                       @if ($access && $viewer && ! $done) data-fw-watch data-url="{{ route('forumwright.courses.watched', ['course' => $course->slug, 'lesson' => $lesson->id]) }}" @endif>
                    <a href="{{ route('forumwright.courses.video', ['course' => $course->slug, 'lesson' => $lesson->id]) }}">{{ __('forumwright::courses.download_video') }}</a>
                </video>
            </div>
        @endif

        <header>
            <p class="text-[13px] font-bold text-fw-accent">{{ __('forumwright::courses.module_lesson', ['module' => ($moduleIndex !== false ? $moduleIndex + 1 : 1), 'n' => ($position !== false ? $position + 1 : 1), 'of' => max(1, $inModule->count())]) }}@if ($lesson->minutes) · {{ $lesson->minutes }} min @endif</p>
            <h1 class="mt-1.5 text-[clamp(1.6rem,3.5vw,2.15rem)] leading-tight font-extrabold text-fw-text">{{ $lesson->title }}</h1>
            @if ($lesson->preview && ! $access)<p class="mt-2 inline-block rounded-full bg-amber-100 px-3 py-1 text-xs font-extrabold text-amber-900 dark:bg-amber-900/40 dark:text-amber-200">{{ __('forumwright::courses.free_preview') }}</p>@endif
        </header>

        @php
            $shown = [$lesson, ...$threadData['shown'] ?? []];
            $aside = trim((string) app(\Forumwright\View\Slots::class)->render('lesson.aside', ['lesson' => $lesson, 'subjects' => $shown, 'viewer' => $viewer]));
        @endphp
        <div class="flex flex-wrap items-start gap-7">
            <div class="fw-prose min-w-0 flex-[999_1_26rem] text-base leading-[1.7] text-fw-text" @auth data-fw-words="lesson-{{ $lesson->id }}" @endauth>{{ app(\Forumwright\Embeds\Embeds::class)->page(\Forumwright\Content\RichText::render((string) $lesson->body), true) }}</div>
            @if ($files->isNotEmpty() || $aside !== '')
            <div class="flex min-w-0 flex-[1_1_15rem] flex-col gap-6 lg:max-w-[18rem]">
            {!! $aside !!}
            @if ($files->isNotEmpty())
                <section aria-label="{{ __('forumwright::courses.files') }}" class="flex min-w-0 flex-col gap-2.5">
                    <h2 class="text-xs font-extrabold tracking-[.08em] text-fw-muted uppercase">{{ __('forumwright::courses.files') }}</h2>
                    @foreach ($files as $f)
                        @php $tone = match ($f->badge()) { 'PDF' => 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-200', 'XLS' => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-200', 'DOC' => 'bg-blue-100 text-blue-800 dark:bg-blue-900/40 dark:text-blue-200', default => 'bg-violet-100 text-violet-800 dark:bg-violet-900/40 dark:text-violet-200' }; @endphp
                        <a href="{{ route('forumwright.courses.file', ['course' => $course->slug, 'file' => $f->id]) }}" class="flex items-center gap-3 rounded-[14px] border border-fw-line bg-fw-surface px-3.5 py-3 text-fw-text no-underline hover:border-fw-accent">
                            <span class="grid size-9 flex-none place-items-center rounded-[10px] text-[10px] font-black {{ $tone }}">{{ $f->badge() }}</span>
                            <span class="min-w-0 flex-1"><span class="line-clamp-2 block text-sm font-semibold break-words">{{ $f->name }}</span><span class="block text-xs text-fw-muted">{{ $f->sizeLabel() }}</span></span>
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M12 4v11m0 0-4-4m4 4 4-4M5 20h14"/></svg>
                            <span class="sr-only">{{ __('forumwright::courses.download') }}</span>
                        </a>
                    @endforeach
                </section>
            @endif
            </div>
            @endif
        </div>

        {{-- Previous, done, next. Sticks to the bottom of the screen on phones. --}}
        <nav aria-label="{{ __('forumwright::courses.lesson_nav') }}" class="sticky bottom-0 z-20 -mx-4 flex items-center gap-2.5 border-t border-fw-line bg-fw-surface px-3.5 pt-3 pb-[max(.75rem,env(safe-area-inset-bottom))] shadow-[0_-10px_30px_-18px_rgba(13,27,61,.35)] sm:static sm:mx-0 sm:rounded-[18px] sm:border sm:p-4 sm:shadow-none">
            @if ($prev)
                <a href="{{ $prev->url($course) }}" class="inline-flex min-h-12 min-w-12 items-center justify-center gap-2 rounded-full border-[1.5px] border-fw-line px-3 font-bold text-fw-text no-underline hover:bg-fw-bg sm:px-[18px]" aria-label="{{ __('forumwright::courses.previous_lesson', ['lesson' => $prev->title]) }}"><span aria-hidden="true" class="rtl:rotate-180">←</span><span class="hidden max-w-[14rem] truncate md:inline">{{ $prev->title }}</span></a>
            @endif
            @if ($access && $viewer)
                <form method="POST" action="{{ route('forumwright.courses.complete', ['course' => $course->slug, 'lesson' => $lesson->id]) }}" class="mx-auto flex flex-1 justify-center sm:flex-none">
                    @csrf
                    <input type="hidden" name="done" value="{{ $done ? '0' : '1' }}"><input type="hidden" name="zone" data-fw-zone>
                    <button data-fw-mark data-done-label="{{ __('forumwright::courses.completed') }}" data-finished-label="{{ __('forumwright::courses.see_finished') }}" aria-pressed="{{ $done ? 'true' : 'false' }}" class="inline-flex min-h-[50px] w-full items-center justify-center gap-2.5 rounded-full px-6 text-base font-extrabold sm:w-auto {{ $done ? 'bg-emerald-600 text-white shadow-[0_10px_24px_-12px_rgba(22,163,74,.8)]' : 'bg-fw-accent text-fw-on-accent shadow-[0_10px_24px_-12px_rgba(43,89,195,.8)]' }}">
                        <span aria-hidden="true">{{ $done ? '✓' : '○' }}</span>{{ $done ? __('forumwright::courses.completed') : __('forumwright::courses.mark_complete') }}
                    </button>
                </form>
            @else
                <span class="flex-1"></span>
            @endif
            @if ($next && ! $nextLocked)
                <a href="{{ $next->url($course) }}" class="inline-flex min-h-12 min-w-12 items-center justify-center gap-2 rounded-full bg-[#14213d] px-3 font-bold text-white no-underline hover:bg-[#1f2f55] sm:px-[18px] dark:bg-white dark:text-[#14213d]" aria-label="{{ __('forumwright::courses.next_lesson', ['lesson' => $next->title]) }}"><span class="hidden max-w-[14rem] truncate md:inline">{{ $next->title }}</span><span aria-hidden="true" class="rtl:rotate-180">→</span></a>
            @elseif ($next)
                <span class="inline-flex min-h-12 items-center gap-2 rounded-full bg-fw-bg px-4 text-sm font-bold text-fw-muted"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>{{ __('forumwright::courses.next_locked') }}</span>
            @endif
        </nav>

        {{-- Questions on this lesson: a thread like any other (mentions, best answers, reports, notifications). Not for strangers of a closed community. --}}
        @unless (app(\Forumwright\Door\Door::class)->outside())
        <section id="questions" aria-labelledby="questions-title" class="flex scroll-mt-24 flex-col gap-4">
            <div class="flex flex-wrap items-center gap-2.5">
                <h2 id="questions-title" class="text-xl font-extrabold text-fw-text">{{ __('forumwright::courses.questions') }}</h2>
                @if ($thread)<span class="rounded-full bg-fw-bg px-2.5 py-0.5 text-xs font-bold text-fw-muted">{{ number_format($thread->replies_count) }}</span>@endif
                <span class="ms-auto text-[13px] text-fw-muted">{{ __('forumwright::courses.questions_help') }}</span>
            </div>
            @if ($threadData)
                @include('forumwright::posts.partials.thread-replies', $threadData + ['post' => $thread, 'threadBase' => $lesson->url($course), 'threadHash' => '#questions', 'group' => null, 'isMember' => true, 'instructorIds' => $instructorIds])
            @elseif ($closed)
                <p class="fw-card p-4 text-fw-muted">{{ __('forumwright::courses.questions_closed') }}</p>
            @elseif ($access && $viewer)
                <p class="fw-card p-4 text-fw-muted">{{ __('forumwright::courses.no_questions') }}</p>
                <form method="POST" data-fw-posts action="{{ route('forumwright.courses.ask', ['course' => $course->slug, 'lesson' => $lesson->id]) }}" class="rounded-[18px] bg-fw-surface p-3.5 shadow-[0_2px_10px_rgba(15,26,46,.06)]">
                    @csrf
                    @include('forumwright::partials.bot-trap')
                    <label for="ask-body" class="sr-only">{{ __('forumwright::courses.ask') }}</label>
                    @include('forumwright::partials.quoted')
                    @include('forumwright::partials.editor-open')
                    <textarea id="ask-body" @include('forumwright::partials.editor-attrs') @include('forumwright::partials.editor-embeds') name="body" rows="3" maxlength="{{ \Forumwright\Groups\Posting::MAX_BODY }}" required placeholder="{{ __('forumwright::courses.ask') }}" class="fw-input">{{ old('body') }}</textarea>
                    @include('forumwright::partials.editor-close', ['for' => 'ask-body'])
                    @error('body')<p class="fw-error" role="alert">{{ $message }}</p>@enderror
                    <div class="mt-2.5 flex justify-end"><button class="fw-btn fw-btn-primary">{{ __('forumwright::courses.ask_button') }}</button></div>
                </form>
            @else
                <p class="fw-card p-4 text-fw-muted">{{ __('forumwright::courses.questions_enrolled_only') }}</p>
            @endif
        </section>
        @endunless
    </div>
</div>
@include('forumwright::partials.words-menu', ['subjects' => $shown])
@endsection
