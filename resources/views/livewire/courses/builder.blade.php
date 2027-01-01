<div class="-mx-4 -mt-6">
    <section class="px-4 pt-6 text-white sm:px-9" style="background: radial-gradient(120% 160% at 95% 0%, {{ $course->color }} 0%, #16264d 55%, #0b1530 100%)">
        <div class="mx-auto flex max-w-7xl flex-wrap items-center gap-3.5">
            <div class="min-w-0 flex-[1_1_20rem]">
                <p class="text-xs font-extrabold tracking-[.08em] text-[#9fb6ff] uppercase">{{ __('forumwright::courses.builder') }}</p>
                <h1 class="mt-1 truncate text-[28px] font-extrabold">{{ $course->title }}</h1>
            </div>
            @if ($course->isPublished())
                <span class="rounded-full bg-[#5be3a0]/20 px-3 py-1.5 text-xs font-extrabold text-[#5be3a0]">● {{ __('forumwright::courses.published') }}</span>
            @else
                <span class="rounded-full bg-white/15 px-3 py-1.5 text-xs font-extrabold text-white">{{ $course->isClosed() ? __('forumwright::courses.closed') : __('forumwright::courses.draft') }}</span>
            @endif
            <a href="{{ $course->url() }}" class="inline-flex min-h-11 items-center rounded-full border-[1.5px] border-white/35 px-[18px] text-sm font-bold text-white no-underline hover:bg-white/10">{{ __('forumwright::courses.preview_student') }}</a>
            <button type="button" wire:click="togglePublish" class="min-h-11 rounded-full bg-[#ffc857] px-[22px] text-sm font-extrabold text-[#1a1300]" @if ($course->isPublished()) data-fw-confirm="{{ trans_choice('forumwright::courses.unpublish_confirm', $course->students_count, ['count' => number_format($course->students_count)]) }}" data-fw-confirm-ok="{{ __('forumwright::courses.unpublish') }}" @endif>{{ $course->isPublished() ? __('forumwright::courses.unpublish') : __('forumwright::courses.publish') }}</button>
        </div>
        <nav aria-label="{{ __('forumwright::courses.builder') }}" class="fw-tabs mx-auto mt-4 flex max-w-7xl gap-x-1 pb-2 sm:pb-0">
            <button type="button" wire:click="$set('tab', 'outline')" @if ($tab === 'outline') aria-current="page" @endif class="shrink-0 rounded-xl px-[18px] py-3 text-sm sm:rounded-b-none {{ $tab === 'outline' ? 'bg-fw-bg font-extrabold text-fw-text' : 'font-semibold text-white/80 hover:text-white' }}">{{ __('forumwright::courses.tab_outline') }}</button>
            <a href="{{ route('forumwright.courses.students', $course->slug) }}" class="shrink-0 px-[18px] py-3 text-sm font-semibold text-white/80 no-underline hover:text-white">{{ __('forumwright::courses.tab_students') }} <span class="rounded-full bg-white/15 px-2">{{ number_format($course->students_count) }}</span></a>
            @if ($canManage)
                <button type="button" wire:click="$set('tab', 'details')" @if ($tab === 'details') aria-current="page" @endif class="shrink-0 rounded-xl px-[18px] py-3 text-sm sm:rounded-b-none {{ $tab === 'details' ? 'bg-fw-bg font-extrabold text-fw-text' : 'font-semibold text-white/80 hover:text-white' }}">{{ __('forumwright::courses.tab_details') }}</button>
            @endif
            <x-forumwright::slot name="course.builder.tabs" :course="$course" />
        </nav>
    </section>

    @if (session('saved'))<p class="fw-status mx-auto mt-4 max-w-7xl" role="status" wire:key="saved-{{ now()->timestamp }}">{{ session('saved') }}</p>@endif

    @if ($course->isClosed() && $course->students_count > 0)
        <div class="mx-auto mt-5 max-w-7xl px-4 sm:px-9"><p class="rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-100">{{ trans_choice('forumwright::courses.closed_builder', $course->students_count, ['count' => number_format($course->students_count)]) }}</p></div>
    @endif

    @if ($tab === 'details' && $canManage)
        <form wire:submit="saveDetails" class="mx-auto mt-6 grid max-w-3xl gap-1 px-4 sm:px-0">
            <label for="cd-title" class="fw-label">{{ __('forumwright::courses.field_title') }}</label>
            <input id="cd-title" wire:model="title" maxlength="120" class="fw-input text-lg font-bold">
            @error('title')<p class="fw-error">{{ $message }}</p>@enderror
            <label for="cd-pitch" class="fw-label">{{ __('forumwright::courses.field_pitch') }}</label>
            <input id="cd-pitch" wire:model="pitch" maxlength="300" class="fw-input">
            <label id="cd-desc-label" for="cd-desc" class="fw-label">{{ __('forumwright::courses.field_description') }}</label>
            <div wire:key="desc-editor">
                @include('forumwright::partials.editor-open')
                <textarea id="cd-desc" @include('forumwright::partials.editor-attrs') data-fw-editor-open wire:model="description" rows="5" class="fw-input"></textarea>
                @include('forumwright::partials.editor-close', ['for' => 'cd-desc'])
            </div>
            <label for="cd-out" class="fw-label">{{ __('forumwright::courses.field_outcomes') }}</label>
            <textarea id="cd-out" wire:model="outcomes" rows="4" class="fw-input" placeholder="{{ __('forumwright::courses.field_outcomes_hint') }}"></textarea>
            <p class="fw-help">{{ __('forumwright::courses.field_outcomes_help') }}</p>
            <div class="mt-3 flex flex-wrap items-end gap-5">
                <div><label for="cd-color" class="fw-label">{{ __('forumwright::courses.field_color') }}</label><input id="cd-color" type="color" wire:model="color" class="h-11 w-16 cursor-pointer rounded-lg border border-fw-line bg-fw-surface"></div>
                <div class="min-w-0 flex-1">
                    <p class="fw-label">{{ __('forumwright::courses.field_cover') }}</p>
                    <div class="flex flex-wrap items-center gap-3.5 rounded-[14px] border border-fw-line bg-fw-bg p-3">
                        @if ($cover)
                            <img src="{{ $cover->temporaryUrl() }}" alt="" class="h-16 w-28 rounded-[10px] object-cover">
                        @else
                            @include('forumwright::courses.partials.cover', ['course' => $course, 'class' => 'h-16 w-28 rounded-[10px] !text-2xl'])
                        @endif
                        <span class="min-w-0 flex-[1_1_9rem] text-sm text-fw-muted">{{ $cover ? __('forumwright::courses.cover_ready') : __('forumwright::courses.cover_help') }}</span>
                        <label class="fw-btn fw-btn-ghost !min-h-10 cursor-pointer">{{ $course->cover_path || $cover ? __('forumwright::courses.replace') : __('forumwright::courses.choose_picture') }}<input id="cd-cover" type="file" wire:model="cover" data-fw-smaller="5120" accept="image/jpeg,image/png,image/gif,image/webp" class="sr-only"></label>
                    </div>
                    @error('cover')<p class="fw-error">{{ $message }}</p>@enderror
                </div>
            </div>
            @php $showPaid = $canSell && ($mayCharge || $course->access === 'paid'); @endphp
            <div class="mt-5">{{-- Safari leaves out a fieldset's own margin in a grid --}}
            <fieldset>
                <legend class="fw-label">{{ __('forumwright::courses.field_access') }}</legend>
                <div class="grid gap-2.5 {{ $showPaid ? 'sm:grid-cols-3' : 'sm:grid-cols-2' }}">
                    <label class="flex cursor-pointer gap-3 rounded-2xl border-2 p-4 {{ $access === 'open' ? 'border-fw-accent bg-fw-accent-soft' : 'border-fw-line' }}"><input type="radio" wire:model.live="access" value="open" class="mt-1"><span><b class="block text-fw-text">{{ __('forumwright::courses.access_open') }}</b><span class="text-sm text-fw-muted">{{ __('forumwright::courses.access_open_help') }}</span></span></label>
                    <label class="flex cursor-pointer gap-3 rounded-2xl border-2 p-4 {{ $access === 'group' ? 'border-fw-accent bg-fw-accent-soft' : 'border-fw-line' }}"><input type="radio" wire:model.live="access" value="group" class="mt-1"><span><b class="block text-fw-text">{{ __('forumwright::courses.access_group') }}</b><span class="text-sm text-fw-muted">{{ __('forumwright::courses.access_group_help') }}</span></span></label>
                    @if ($showPaid)
                        <label class="flex cursor-pointer gap-3 rounded-2xl border-2 p-4 {{ $access === 'paid' ? 'border-fw-accent bg-fw-accent-soft' : 'border-fw-line' }}"><input type="radio" wire:model.live="access" value="paid" class="mt-1"><span><b class="flex items-center gap-2 text-fw-text">{{ __('forumwright::courses.access_paid') }} <span class="rounded-full bg-[#14213d] px-2 py-px text-[10px] font-extrabold text-[#ffc857]">PRO</span></b><span class="text-sm text-fw-muted">{{ __('forumwright::courses.access_paid_help') }}</span></span></label>
                    @endif
                </div>
                @if ($canSell && ! $showPaid)<p class="fw-help mt-2">{{ __('forumwright::courses.only_allowed') }}</p>@endif
                {{-- Always there, so a screen reader reads the warning out when it appears. --}}
                <div role="status">@if ($canSell && ! $mayCharge && $course->access === 'paid' && $access !== 'paid')<p class="mt-3 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-100">{{ __('forumwright::courses.price_goes') }}</p>@endif</div>
                @error('charge')<p class="fw-error" role="alert">{{ $message }}</p>@enderror
                <x-forumwright::slot name="course.access" :course="$course" :access="$access" />
            </fieldset>
            </div>
            @if ($access === 'paid' && $canSell && ! $mayCharge)
                <div class="mt-3"><p class="text-lg font-extrabold text-fw-text">{{ $course->priceLabel() }}</p><p class="fw-help">{{ __('forumwright::courses.only_allowed_on') }}</p></div>
            @elseif ($access === 'paid' && $canSell)
                <div class="mt-3 flex flex-wrap items-end gap-3">
                    <div><label for="cd-price" class="fw-label">{{ __('forumwright::courses.field_price') }}</label><input id="cd-price" wire:model="price" inputmode="decimal" placeholder="49" class="fw-input !my-0 w-32 text-lg font-bold"></div>
                    <div><label for="cd-cur" class="fw-label">{{ __('forumwright::courses.field_currency') }}</label><select id="cd-cur" wire:model="currency" class="fw-input !my-0">@foreach (['usd' => 'USD', 'eur' => 'EUR', 'gbp' => 'GBP', 'cad' => 'CAD', 'aud' => 'AUD', 'nzd' => 'NZD'] as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
                    <p class="fw-help w-full">{{ __('forumwright::courses.price_help') }}</p>
                </div>
                @error('price')<p class="fw-error">{{ $message }}</p>@enderror
            @endif
            @if ($access === 'group' || $access === 'paid')
                <label for="cd-group" class="fw-label">{{ $access === 'paid' ? __('forumwright::courses.field_group_also') : __('forumwright::courses.field_group') }}</label>
                @php $kept = $accessGroupId !== null && $accessGroupId === $course->access_group_id && ! $groups->has($accessGroupId); @endphp
                @if ($access === 'group' && $groups->isEmpty() && ! $kept)<p class="text-sm text-fw-muted">{{ __('forumwright::courses.group_none') }} <a href="{{ route('forumwright.groups') }}" class="font-semibold text-fw-accent">{{ __('forumwright::courses.group_make') }}</a></p>@endif
                <select id="cd-group" wire:model="accessGroupId" class="fw-input" @error('accessGroupId') aria-invalid="true" aria-describedby="cd-group-e" @enderror>
                    <option value="">{{ $access === 'paid' ? __('forumwright::courses.no_group') : __('forumwright::courses.pick_group') }}</option>
                    @if ($kept)<option value="{{ $accessGroupId }}">{{ __('forumwright::notifications.a_group') }}</option>@endif
                    @foreach ($groups as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                </select>
                @error('accessGroupId')<p id="cd-group-e" class="fw-error" role="alert">{{ $message }}</p>@enderror
            @endif
            <div class="mt-6 flex justify-end"><button class="fw-btn fw-btn-primary">{{ __('forumwright::courses.save_details') }}</button></div>
        </form>
        @include('forumwright::livewire.courses.builder-owner')
    @else
        <div class="mx-auto mt-6 flex max-w-7xl flex-wrap items-start gap-6 px-4 pb-12 sm:px-9">
            <section aria-label="{{ __('forumwright::courses.tab_outline') }}" class="flex min-w-0 flex-[1_1_22rem] flex-col gap-3 lg:max-w-[30rem]">
                <p class="text-[13px] text-fw-muted">{{ __('forumwright::courses.drag_help') }}</p>
                <div wire:sort="sortModule" class="flex flex-col gap-3">
                    @foreach ($modules as $mi => $m)
                        @php
                            $rule = match ($m->unlock) {
                                'date' => [__('forumwright::courses.rule_date', ['date' => $m->unlock_at?->isoFormat('MMM D') ?? '?']), 'bg-amber-100 text-amber-900 dark:bg-amber-900/40 dark:text-amber-200'],
                                'days' => [trans_choice('forumwright::courses.rule_days', (int) $m->unlock_days, ['count' => $m->unlock_days]), 'bg-amber-100 text-amber-900 dark:bg-amber-900/40 dark:text-amber-200'],
                                'after' => [__('forumwright::courses.rule_after'), 'bg-fw-bg text-fw-text'],
                                default => [__('forumwright::courses.rule_now'), 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-200'],
                            };
                            $selected = $moduleId === $m->id || ($lesson && $lesson->module_id === $m->id);
                        @endphp
                        <div wire:sort:item="{{ $m->id }}" wire:key="mod-{{ $m->id }}" class="rounded-2xl bg-fw-surface {{ $selected ? 'border-2 border-fw-accent' : 'border border-fw-line' }}">
                            <div class="flex items-center gap-2.5 px-3.5 py-3">
                                <span wire:sort:handle class="grid size-8 cursor-grab place-items-center rounded-lg text-fw-muted hover:bg-fw-bg" title="{{ __('forumwright::courses.drag') }}"><svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="9" cy="6" r="1.6"/><circle cx="15" cy="6" r="1.6"/><circle cx="9" cy="12" r="1.6"/><circle cx="15" cy="12" r="1.6"/><circle cx="9" cy="18" r="1.6"/><circle cx="15" cy="18" r="1.6"/></svg><span class="sr-only">{{ __('forumwright::courses.drag') }}</span></span>
                                <button type="button" wire:click="selectModule({{ $m->id }})" class="min-w-0 flex-1 text-start"><span class="line-clamp-2 block font-bold text-fw-text">{{ $mi + 1 }} · {{ $m->title }}</span><span class="block text-xs text-fw-muted">{{ trans_choice('forumwright::courses.lessons_count', $m->lessons->count(), ['count' => $m->lessons->count()]) }} · {{ (int) $m->lessons->sum('minutes') }} min</span></button>
                                <span class="rounded-full px-2.5 py-1 text-[11px] font-extrabold {{ $rule[1] }}">{{ $rule[0] }}</span>
                            </div>
                            <ol wire:sort="sortLesson" wire:sort:group="lessons" wire:sort:group-id="{{ $m->id }}" class="m-0 min-h-2 list-none px-2.5 pb-1">
                                @foreach ($m->lessons as $l)
                                    @php $kind = $l->video_kind !== 'none' ? ['▶', 'bg-blue-100 text-blue-800 dark:bg-blue-900/40 dark:text-blue-200'] : ['T', 'bg-violet-100 text-violet-800 dark:bg-violet-900/40 dark:text-violet-200']; @endphp
                                    <li wire:sort:item="{{ $l->id }}" wire:key="les-{{ $l->id }}" class="flex items-center gap-2.5 rounded-[10px] px-2 py-1.5 text-sm {{ $lessonId === $l->id ? 'bg-fw-accent-soft font-bold text-fw-text shadow-[inset_3px_0_0_var(--fw-accent)] rtl:shadow-[inset_-3px_0_0_var(--fw-accent)]' : '' }}">
                                        <span wire:sort:handle class="grid size-7 cursor-grab place-items-center rounded-md text-fw-muted hover:bg-fw-bg"><svg width="12" height="12" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="9" cy="6" r="1.6"/><circle cx="15" cy="6" r="1.6"/><circle cx="9" cy="12" r="1.6"/><circle cx="15" cy="12" r="1.6"/><circle cx="9" cy="18" r="1.6"/><circle cx="15" cy="18" r="1.6"/></svg><span class="sr-only">{{ __('forumwright::courses.drag') }}</span></span>
                                        <span class="grid size-[26px] flex-none place-items-center rounded-lg text-[10px] font-black {{ $kind[1] }}" aria-hidden="true">{{ $kind[0] }}</span>
                                        <button type="button" wire:click="selectLesson({{ $l->id }})" class="min-h-9 min-w-0 flex-1 truncate text-start text-fw-text">{{ $l->title }}</button>
                                        @if ($l->preview)<span class="rounded-full bg-amber-100 px-2 text-[10px] font-extrabold text-amber-900 dark:bg-amber-900/40 dark:text-amber-200">{{ __('forumwright::courses.preview_short') }}</span>@endif
                                        @if (! $l->isPublished())<span class="rounded-full bg-fw-bg px-2 text-[10px] font-extrabold text-fw-muted uppercase">{{ __('forumwright::courses.draft') }}</span>@endif
                                    </li>
                                @endforeach
                            </ol>
                            <button type="button" wire:sort:ignore wire:click="addLesson({{ $m->id }})" class="mx-3.5 mb-3 min-h-10 rounded-[10px] border-[1.5px] border-dashed border-fw-line px-3.5 text-[13px] font-bold text-fw-accent hover:border-fw-accent">+ {{ __('forumwright::courses.add_lesson') }}</button>
                        </div>
                    @endforeach
                </div>
                <button type="button" wire:click="addModule" class="min-h-12 rounded-[14px] border-[1.5px] border-dashed border-fw-accent bg-fw-accent-soft text-sm font-extrabold text-fw-accent">+ {{ __('forumwright::courses.add_module') }}</button>
                <details class="rounded-2xl border border-fw-line bg-fw-surface">
                    <summary class="flex min-h-12 cursor-pointer list-none items-center gap-2.5 px-4 text-sm font-bold text-fw-text [&::-webkit-details-marker]:hidden">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 10h18M9 4v16"/></svg>
                        {{ __('forumwright::courses.outline_import') }}
                    </summary>
                    <form wire:submit="importOutline" class="grid gap-2 border-t border-fw-line p-4">
                        <p class="text-[13px] text-fw-muted">{{ __('forumwright::courses.outline_help') }}</p>
                        <label for="outline-paste" class="sr-only">{{ __('forumwright::courses.outline_import') }}</label>
                        <textarea id="outline-paste" wire:model="outlineText" rows="6" class="fw-input !my-0 font-mono text-[13px]" placeholder="module&#9;lesson&#9;video&#9;text&#9;minutes&#10;Your darkroom&#9;What you need&#9;https://youtu.be/…&#9;A short intro&#9;9"></textarea>
                        @error('outlineText')<p class="fw-error">{{ $message }}</p>@enderror
                        <button class="fw-btn fw-btn-primary justify-self-end">{{ __('forumwright::courses.outline_add') }}</button>
                    </form>
                </details>
            </section>

            <section aria-label="{{ __('forumwright::courses.editor') }}" class="min-w-0 flex-[999_1_28rem]">
                @if ($lesson)
                    <form wire:submit="saveLesson" wire:key="lesson-{{ $lesson->id }}" class="flex flex-col gap-4 rounded-[20px] border border-fw-line bg-fw-surface p-5 shadow-[0_18px_40px_-28px_rgba(13,27,61,.45)] sm:p-6">
                        <div class="flex items-center gap-2.5"><span class="text-xs font-extrabold tracking-[.08em] text-fw-accent uppercase">{{ __('forumwright::courses.editing_lesson') }}</span>
                            <span class="ms-auto text-xs text-fw-muted" wire:loading wire:target="saveLesson">{{ __('forumwright::courses.saving') }}</span></div>
                        <div>
                            <label for="le-title" class="text-[13px] font-bold text-fw-text">{{ __('forumwright::courses.field_title') }}</label>
                            <input id="le-title" wire:model="lTitle" maxlength="160" class="fw-input mt-1.5 text-[17px] font-bold">
                            @error('lTitle')<p class="fw-error">{{ $message }}</p>@enderror
                        </div>
                        <fieldset>
                            <legend class="text-[13px] font-bold text-fw-text">{{ __('forumwright::courses.video') }}</legend>
                            <div class="mt-1.5 flex flex-wrap gap-2" role="radiogroup">
                                @foreach (['none' => __('forumwright::courses.video_none'), 'embed' => __('forumwright::courses.video_link'), 'upload' => __('forumwright::courses.video_upload')] as $k => $label)
                                    <label class="fw-prefix-pick !opacity-100"><input type="radio" wire:model.live="lVideoKind" value="{{ $k }}" class="sr-only"><span class="inline-flex min-h-9 items-center rounded-full border border-fw-line px-3.5 text-sm font-semibold {{ $lVideoKind === $k ? 'bg-fw-accent text-fw-on-accent' : 'bg-fw-surface text-fw-text' }}">{{ $label }}</span></label>
                                @endforeach
                            </div>
                            @if ($lVideoKind === 'embed')
                                <input wire:model.live.debounce.400ms="lVideoUrl" type="url" placeholder="https://www.youtube.com/watch?v=…" aria-label="{{ __('forumwright::courses.video_link') }}" class="fw-input mt-2.5">
                                @error('lVideoUrl')<p class="fw-error">{{ $message }}</p>@enderror
                                <p class="fw-help">{{ __('forumwright::courses.video_link_help') }}</p>
                                @if ($embed)<div class="relative mt-2 aspect-video overflow-hidden rounded-xl bg-[#0b1220]"><iframe src="{{ $embed }}" title="{{ $lTitle }}" class="absolute inset-0 size-full" allowfullscreen loading="lazy"></iframe></div>@endif
                            @elseif ($lVideoKind === 'upload')
                                <div class="mt-2.5 flex flex-wrap items-center gap-3.5 rounded-[14px] border border-fw-line bg-fw-bg p-3">
                                    @if ($video)
                                        <video src="{{ $video->temporaryUrl() }}" preload="metadata" class="h-[68px] w-[120px] rounded-[10px] bg-black object-cover" x-on:loadedmetadata="$wire.set('lVideoSeconds', Math.round($event.target.duration), false)"></video>
                                        <span class="min-w-0 flex-[1_1_9rem] text-sm"><b class="block truncate text-fw-text">{{ $video->getClientOriginalName() }}</b><span class="text-xs text-fw-muted">{{ __('forumwright::courses.video_ready') }}</span></span>
                                    @elseif ($lesson->video_path)
                                        <video src="{{ route('forumwright.courses.video', ['course' => $course->slug, 'lesson' => $lesson->id]) }}" preload="metadata" class="h-[68px] w-[120px] rounded-[10px] bg-black object-cover" x-on:loadedmetadata="if (! $wire.lVideoSeconds) $wire.set('lVideoSeconds', Math.round($event.target.duration), false)"></video>
                                        <span class="min-w-0 flex-[1_1_9rem] text-sm"><b class="block text-fw-text">{{ __('forumwright::courses.video_uploaded') }}</b><span class="text-xs text-fw-muted">@if ($lesson->video_seconds){{ gmdate($lesson->video_seconds >= 3600 ? 'G:i:s' : 'i:s', $lesson->video_seconds) }} · @endif{{ __('forumwright::courses.video_done_at') }}</span></span>
                                    @else
                                        <span class="min-w-0 flex-[1_1_9rem] text-sm text-fw-muted">{{ __('forumwright::courses.video_pick', ['mb' => $videoLimit]) }}</span>
                                    @endif
                                    <label class="fw-btn fw-btn-ghost !min-h-10 cursor-pointer">{{ $lesson->video_path || $video ? __('forumwright::courses.replace') : __('forumwright::courses.choose_video') }}<input type="file" wire:model="video" accept="video/mp4,video/webm,video/quicktime,.m4v" class="sr-only"></label>
                                </div>
                                <div wire:loading wire:target="video" class="mt-2 text-sm text-fw-muted">{{ __('forumwright::courses.uploading') }}</div>
                                @error('video')<p class="fw-error">{{ $message }}</p>@enderror
                            @endif
                        </fieldset>
                        <div>
                            <label id="le-body-label" for="le-body" class="text-[13px] font-bold text-fw-text">{{ __('forumwright::courses.lesson_text') }}</label>
                            <div class="mt-1.5">
                                @include('forumwright::partials.editor-open')
                                <textarea id="le-body" @include('forumwright::partials.editor-attrs') @include('forumwright::partials.editor-embeds', ['page' => true]) data-fw-editor-open wire:model="lBody" rows="8" class="fw-input"></textarea>
                                @include('forumwright::partials.editor-close', ['for' => 'le-body'])
                                @error('lBody')<p class="fw-error" role="alert">{{ $message }}</p>@enderror
                            </div>
                        </div>
                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <p class="text-[13px] font-bold text-fw-text">{{ __('forumwright::courses.files') }}</p>
                                <ul class="mt-1.5 grid gap-1.5 rounded-xl bg-fw-bg p-2.5 text-[13px]">
                                    @foreach ($files as $f)
                                        <li class="flex items-center gap-2" wire:key="f-{{ $f->id }}"><b class="rounded-md bg-fw-surface px-1.5 text-[10px] text-fw-text">{{ $f->badge() }}</b><span class="min-w-0 flex-1 truncate text-fw-text">{{ $f->name }}</span><button type="button" wire:click="removeFile({{ $f->id }})" data-fw-confirm="{{ __('forumwright::courses.remove_file_confirm', ['name' => $f->name]) }}" data-fw-confirm-ok="{{ __('forumwright::courses.remove') }}" class="text-xs font-bold text-fw-danger">{{ __('forumwright::courses.remove') }}</button></li>
                                    @endforeach
                                    <li><label class="cursor-pointer font-bold text-fw-accent">+ {{ __('forumwright::courses.add_file') }}<input type="file" wire:model="newFiles" multiple class="sr-only"></label>
                                        @if ($newFiles)<span class="ms-1 text-fw-muted">{{ trans_choice('forumwright::courses.files_waiting', count($newFiles), ['count' => count($newFiles)]) }}</span>@endif</li>
                                </ul>
                                @if ($said = $errors->first('newFiles') ?: $errors->first('newFiles.*'))<p class="fw-error" role="alert">{{ $said }}</p>@endif
                            </div>
                            <div class="grid content-start gap-2.5 text-sm text-fw-text">
                                <label class="flex items-center gap-2.5"><input type="checkbox" wire:model="lPublished" class="size-[18px]">{{ __('forumwright::courses.lesson_published') }}</label>
                                <label class="flex items-center gap-2.5"><input type="checkbox" wire:model="lRequired" class="size-[18px]">{{ __('forumwright::courses.lesson_required') }}</label>
                                <label class="flex items-center gap-2.5"><input type="checkbox" wire:model="lPreview" class="size-[18px]">{{ __('forumwright::courses.lesson_preview') }}</label>
                                <label class="flex items-center gap-2.5">{{ __('forumwright::courses.length') }} <input type="number" min="0" max="999" wire:model="lMinutes" class="fw-input !my-0 w-20"> min</label>
                            </div>
                        </div>
                        @if ($course->priceLabel())
                            <div class="flex flex-wrap items-center gap-3.5 rounded-2xl border border-amber-300 bg-gradient-to-br from-amber-50 to-amber-100 p-4 dark:border-amber-800 dark:from-amber-950/40 dark:to-amber-900/30">
                                <span class="rounded-full bg-[#14213d] px-2.5 py-1 text-[11px] font-extrabold text-[#ffc857]">PRO</span>
                                <p class="min-w-0 flex-1 text-sm text-amber-950 dark:text-amber-100">{!! __('forumwright::courses.paid_strip', ['price' => '<b>'.e($course->priceLabel()).'</b>']) !!}@if ($course->access_group_id && ($g = $groups[$course->access_group_id] ?? null)) {!! __('forumwright::courses.paid_strip_group', ['group' => '<b>'.e($g).'</b>']) !!}@endif {{ __('forumwright::courses.paid_strip_stripe') }}</p>
                                @if ($canManage)<button type="button" wire:click="$set('tab', 'details')" class="text-[13px] font-extrabold text-amber-900 dark:text-amber-200">{{ __('forumwright::courses.change') }}</button>@endif
                            </div>
                        @endif
                        <div class="flex flex-wrap items-center gap-2.5 border-t border-fw-line pt-4">
                            <button type="button" wire:click="deleteLesson" data-fw-confirm="{{ __('forumwright::courses.delete_lesson_confirm') }}" data-fw-confirm-ok="{{ __('forumwright::courses.delete') }}" class="fw-btn fw-btn-quiet text-fw-danger">{{ __('forumwright::courses.delete_lesson') }}</button>
                            <a href="{{ $lesson->url($course) }}" class="fw-btn fw-btn-ghost ms-auto no-underline">{{ __('forumwright::courses.view_lesson') }}</a>
                            <button class="fw-btn fw-btn-primary" wire:loading.attr="disabled" wire:target="saveLesson,video,newFiles">{{ __('forumwright::courses.save_lesson') }}</button>
                        </div>
                    </form>
                @elseif ($moduleId)
                    <form wire:submit="saveModule" wire:key="module-{{ $moduleId }}" class="flex flex-col gap-3 rounded-[20px] border border-fw-line bg-fw-surface p-5 sm:p-6">
                        <span class="text-xs font-extrabold tracking-[.08em] text-fw-accent uppercase">{{ __('forumwright::courses.editing_module') }}</span>
                        <label for="mo-title" class="text-[13px] font-bold text-fw-text">{{ __('forumwright::courses.field_title') }}</label>
                        <input id="mo-title" wire:model="mTitle" maxlength="120" class="fw-input !mt-0 text-[17px] font-bold">
                        @error('mTitle')<p class="fw-error">{{ $message }}</p>@enderror
                        <fieldset class="mt-2">
                            <legend class="text-[13px] font-bold text-fw-text">{{ __('forumwright::courses.unlock') }}</legend>
                            <div class="mt-2 grid gap-2 sm:grid-cols-2">
                                @foreach (['now' => __('forumwright::courses.unlock_now'), 'date' => __('forumwright::courses.unlock_date'), 'days' => __('forumwright::courses.unlock_days'), 'after' => __('forumwright::courses.unlock_after')] as $k => $label)
                                    <label class="flex cursor-pointer items-center gap-2.5 rounded-xl border-2 px-3.5 py-3 text-sm {{ $mUnlock === $k ? 'border-fw-accent bg-fw-accent-soft font-bold text-fw-text' : 'border-fw-line text-fw-text' }}"><input type="radio" wire:model.live="mUnlock" value="{{ $k }}">{{ $label }}</label>
                                @endforeach
                            </div>
                        </fieldset>
                        @if ($mUnlock === 'date')
                            <label for="mo-date" class="text-[13px] font-bold text-fw-text">{{ __('forumwright::courses.unlock_on') }}</label>
                            <input id="mo-date" type="date" wire:model="mUnlockAt" class="fw-input !mt-0 max-w-xs">
                            @error('mUnlockAt')<p class="fw-error">{{ $message }}</p>@enderror
                        @elseif ($mUnlock === 'days')
                            <label class="flex flex-wrap items-center gap-2.5 text-sm text-fw-text"><input type="number" min="1" max="365" wire:model="mUnlockDays" class="fw-input !my-0 w-24">{{ __('forumwright::courses.unlock_days_after') }}</label>
                            @error('mUnlockDays')<p class="fw-error">{{ $message }}</p>@enderror
                        @endif
                        <div class="mt-2 flex flex-wrap items-center gap-2.5 border-t border-fw-line pt-4">
                            <button type="button" wire:click="deleteModule" data-fw-confirm="{{ __('forumwright::courses.delete_module_confirm') }}" data-fw-confirm-ok="{{ __('forumwright::courses.delete') }}" class="fw-btn fw-btn-quiet text-fw-danger">{{ __('forumwright::courses.delete_module') }}</button>
                            <button class="fw-btn fw-btn-primary ms-auto">{{ __('forumwright::courses.save_module') }}</button>
                        </div>
                    </form>
                @else
                    <p class="fw-card p-6 text-fw-muted">{{ __('forumwright::courses.pick_something') }}</p>
                @endif
            </section>
        </div>
    @endif
</div>
