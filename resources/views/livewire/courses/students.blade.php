@php
    $tones = ['open' => 'bg-blue-100 text-blue-800 dark:bg-blue-900/40 dark:text-blue-200', 'group' => 'bg-violet-100 text-violet-800 dark:bg-violet-900/40 dark:text-violet-200', 'purchase' => 'bg-blue-100 text-blue-800 dark:bg-blue-900/40 dark:text-blue-200',
        'import' => 'bg-teal-100 text-teal-800 dark:bg-teal-900/40 dark:text-teal-200', 'owner' => 'bg-amber-100 text-amber-900 dark:bg-amber-900/40 dark:text-amber-200'];
@endphp
<div class="-mx-4 -mt-6">
    <section class="px-4 pt-6 pb-5 text-white sm:px-9" style="background: radial-gradient(120% 160% at 95% 0%, {{ $course->color }} 0%, #16264d 55%, #0b1530 100%)">
        <div class="mx-auto flex max-w-7xl flex-wrap items-center gap-3.5">
            <div class="min-w-0 flex-[1_1_20rem]"><p class="text-xs font-extrabold tracking-[.08em] text-[#9fb6ff] uppercase">{{ __('forumwright::courses.tab_students') }}</p><h1 class="mt-1 truncate text-[28px] font-extrabold">{{ $course->title }}</h1></div>
            <a href="{{ route('forumwright.courses.build', $course->slug) }}" class="inline-flex min-h-11 items-center rounded-full border-[1.5px] border-white/35 px-[18px] text-sm font-bold text-white no-underline hover:bg-white/10"><span aria-hidden="true" class="me-1 inline-block rtl:rotate-180">←</span>{{ __('forumwright::courses.back_to_builder') }}</a>
        </div>
    </section>

    <div class="mx-auto flex max-w-7xl flex-col gap-5 px-4 py-6 sm:px-9">
        @if (session('saved'))<p class="fw-status" role="status">{{ session('saved') }}</p>@endif
        @foreach ($mayGive ? $imports : [] as $src => $n)
            <div class="flex flex-wrap items-center gap-3 rounded-[18px] border border-teal-200 bg-teal-50 p-4 dark:border-teal-800 dark:bg-teal-950/40">
                <span class="grid size-10 place-items-center rounded-xl bg-teal-600 font-black text-white" aria-hidden="true">↓</span>
                <p class="min-w-0 flex-1 text-sm text-teal-950 dark:text-teal-100">{{ trans_choice('forumwright::courses.imported_waiting', (int) $n, ['count' => number_format((int) $n), 'source' => \Forumwright\Import\ImportSource::SOURCES[$src]['name'] ?? $src]) }}</p>
                <button type="button" wire:click="grantImported('{{ $src }}')" data-fw-confirm="{{ trans_choice('forumwright::courses.imported_confirm', (int) $n, ['count' => number_format((int) $n), 'source' => \Forumwright\Import\ImportSource::SOURCES[$src]['name'] ?? $src]) }}" data-fw-confirm-ok="{{ __('forumwright::courses.give_access') }}" class="fw-btn fw-btn-primary !min-h-11">{{ __('forumwright::courses.imported_button') }}</button>
            </div>
        @endforeach
        <div class="grid grid-cols-[repeat(auto-fit,minmax(min(14rem,100%),1fr))] gap-4">
            <div class="rounded-[18px] p-5 text-white" style="background: radial-gradient(120% 140% at 100% 0%, #2b59c3, #16264d 60%, #0b1530)">
                <p class="text-xs font-extrabold tracking-[.06em] text-[#9fb6ff] uppercase">{{ __('forumwright::courses.stat_students') }}</p>
                <p class="mt-1.5 text-4xl font-extrabold">{{ number_format($active) }}</p>
                <p class="text-[13px] font-bold text-[#5be3a0]">{{ trans_choice('forumwright::courses.new_this_week', $week, ['count' => $week]) }}</p>
            </div>
            <div class="fw-card p-5">
                <p class="text-xs font-extrabold tracking-[.06em] text-fw-muted uppercase">{{ __('forumwright::courses.stat_finished') }}</p>
                <p class="mt-1.5 text-4xl font-extrabold text-emerald-700 dark:text-emerald-300">{{ $active ? (int) round(100 * $finished / $active) : 0 }}%</p>
                <p class="text-[13px] text-fw-muted">{{ __('forumwright::courses.of_students', ['done' => number_format($finished), 'all' => number_format($active)]) }}</p>
            </div>
            <x-forumwright::slot name="course.stats" :course="$course" />
            <div class="rounded-[18px] border border-amber-200 bg-amber-50 p-5 dark:border-amber-800 dark:bg-amber-950/40">
                <p class="text-xs font-extrabold tracking-[.06em] text-amber-900 uppercase dark:text-amber-200">{{ __('forumwright::courses.stat_stop') }}</p>
                @if ($drop)
                    <p class="mt-2.5 text-[20px] leading-snug font-extrabold text-amber-950 dark:text-amber-100">{{ $drop['title'] }}</p>
                    <p class="text-[13px] text-amber-900 dark:text-amber-200">{{ __('forumwright::courses.stop_help', ['pct' => $drop['d']]) }}</p>
                @else
                    <p class="mt-2.5 text-sm text-amber-900 dark:text-amber-200">{{ __('forumwright::courses.stop_none') }}</p>
                @endif
            </div>
        </div>

        <div class="flex flex-wrap items-start gap-5">
            <section aria-labelledby="funnel-t" class="fw-card min-w-0 flex-[1_1_20rem] p-5 lg:max-w-[26rem]">
                <h2 id="funnel-t" class="font-bold text-fw-text">{{ __('forumwright::courses.funnel') }}</h2>
                <p class="mb-4 text-[13px] text-fw-muted">{{ __('forumwright::courses.funnel_help') }}</p>
                <ol class="grid gap-2.5">
                    @forelse ($funnel as $i => $f)
                        <li class="grid grid-cols-[minmax(0,9rem)_minmax(0,1fr)_2.75rem] items-center gap-2.5 text-[13px]">
                            <span class="truncate text-fw-text">{{ $f['title'] }}</span>
                            <span class="h-3 overflow-hidden rounded-full bg-fw-bg"><span class="block h-full rounded-full {{ $drop && $drop['title'] === $f['title'] ? 'bg-amber-500' : 'bg-fw-accent' }}" style="inline-size: {{ $f['pct'] }}%"></span></span>
                            <span class="text-end font-bold text-fw-text">{{ $f['pct'] }}%</span>
                        </li>
                    @empty
                        <li class="text-sm text-fw-muted">{{ __('forumwright::courses.no_lessons_yet') }}</li>
                    @endforelse
                </ol>
            </section>

            <section aria-labelledby="students-t" class="fw-card min-w-0 flex-[999_1_32rem] p-5">
                <div class="mb-3.5 flex flex-wrap items-center gap-3">
                    <h2 id="students-t" class="font-bold text-fw-text">{{ __('forumwright::courses.tab_students') }}</h2>
                    <label class="ms-auto"><span class="sr-only">{{ __('forumwright::courses.find_student') }}</span><input type="search" wire:model.live.debounce.300ms="q" placeholder="{{ __('forumwright::courses.find_student') }}" class="fw-input !my-0 w-52"></label>
                    @if ($mayGive)<form wire:submit="giveAccess" class="flex items-center gap-2">
                        <label><span class="sr-only">{{ __('forumwright::courses.give_handle') }}</span><input wire:model="give" placeholder="@handle" class="fw-input !my-0 w-36"></label>
                        <button class="fw-btn fw-btn-primary !min-h-11">{{ __('forumwright::courses.give_access') }}</button>
                    </form>@endif
                </div>
                @error('give')<p class="fw-error mb-2">{{ $message }}</p>@enderror
                <div class="overflow-x-auto">
                    <table class="w-full text-sm max-sm:block sm:min-w-[34rem]">
                        <thead class="max-sm:sr-only"><tr class="border-b border-fw-line text-start text-[11px] font-extrabold tracking-[.06em] text-fw-muted uppercase">
                            <th class="py-2 text-start">{{ __('forumwright::courses.col_student') }}</th><th class="py-2 text-start">{{ __('forumwright::courses.col_access') }}</th><th class="py-2 text-start">{{ __('forumwright::courses.col_progress') }}</th><th class="py-2 text-start">{{ __('forumwright::courses.col_seen') }}</th><th class="py-2"><span class="sr-only">{{ __('forumwright::courses.col_actions') }}</span></th>
                        </tr></thead>
                        <tbody class="max-sm:block">
                            @forelse ($page as $e)
                                @php $pct = $requiredCount ? (int) floor(100 * (int) ($done[$e->user_id] ?? 0) / $requiredCount) : 0; $ended = $e->ended_at !== null; @endphp
                                {{-- On a phone each student is a small card: name and access, then progress and the button. --}}
                                <tr class="border-b border-fw-line/60 max-sm:grid max-sm:grid-cols-[minmax(0,1fr)_auto] max-sm:items-center max-sm:gap-x-3 max-sm:py-2" wire:key="e-{{ $e->id }}">
                                    <td class="py-2.5 max-sm:py-1"><span class="flex min-w-0 items-center gap-2.5">@if ($e->user)@include('forumwright::partials.avatar', ['user' => $e->user, 'size' => 32])<a href="{{ route('forumwright.profile', $e->user->handle) }}" class="truncate font-bold text-fw-text no-underline">{{ $e->user->display_name }}</a>@endif</span></td>
                                    <td class="py-2.5 max-sm:py-1 max-sm:text-end"><span class="rounded-full px-2.5 py-1 text-[11px] font-extrabold uppercase {{ $ended ? 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-200' : ($tones[$e->source] ?? $tones['open']) }}">{{ $ended ? __('forumwright::courses.ended_'.($e->ended_reason ?? 'owner')) : __('forumwright::courses.source_'.$e->source) }}</span></td>
                                    <td class="py-2.5 max-sm:py-1"><span class="flex items-center gap-2"><span class="h-2 w-28 overflow-hidden rounded-full bg-fw-bg"><span class="block h-full rounded-full {{ $pct >= 100 ? 'bg-emerald-600' : ($ended ? 'bg-fw-line' : 'bg-fw-accent') }}" style="inline-size: {{ $pct }}%"></span></span><b class="w-10 text-[13px] text-fw-text">{{ $pct }}%</b></span></td>
                                    <td class="py-2.5 text-[13px] text-fw-muted max-sm:hidden">{{ $e->last_seen_at ? $e->last_seen_at->diffForHumans() : __('forumwright::courses.not_started') }}</td>
                                    <td class="py-2.5 text-end max-sm:py-0">
                                        @if (! $mayGive)
                                        @elseif ($ended)
                                            <button type="button" wire:click="restoreAccess({{ $e->user_id }})" class="min-h-11 text-[13px] font-bold text-fw-accent">{{ __('forumwright::courses.restore_access') }}</button>
                                        @else
                                            <button type="button" wire:click="removeAccess({{ $e->user_id }})" data-fw-confirm="{{ __('forumwright::courses.remove_access_confirm', ['name' => $e->user?->display_name ?? '']) }}{{ $e->source === 'purchase' ? ' '.__('forumwright::courses.remove_access_paid') : '' }}" data-fw-confirm-ok="{{ __('forumwright::courses.remove_access') }}" data-fw-confirm-danger class="min-h-11 text-[13px] font-bold text-fw-danger">{{ __('forumwright::courses.remove_access') }}</button>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr class="max-sm:block"><td colspan="5" class="max-sm:block py-6 text-center text-fw-muted">{{ __('forumwright::courses.no_students') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="mt-3">{{ $page->links() }}</div>
            </section>
        </div>
    </div>
</div>
