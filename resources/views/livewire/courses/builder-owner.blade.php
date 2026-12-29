{{-- Details, below the form: who teaches the course, and deleting it. For its owner and admins. --}}
<div class="mx-auto grid max-w-3xl gap-5 px-4 pt-6 pb-12 sm:px-0">
    <section aria-labelledby="teach-t" class="fw-card p-5">
        <h2 id="teach-t" class="text-lg font-extrabold text-fw-text">{{ __('forumwright::courses.instructors') }}</h2>
        <p class="mt-1 text-sm text-fw-muted">{{ __('forumwright::courses.instructors_help') }}</p>
        <ul class="mt-3 divide-y divide-fw-line border-t border-fw-line">
            @foreach ($teachers as $t)
                @continue($t->user === null)
                <li class="flex items-center gap-3 py-2.5" wire:key="t-{{ $t->id }}">
                    @include('forumwright::partials.avatar', ['user' => $t->user, 'size' => 36])
                    <span class="min-w-0 flex-1"><a href="{{ route('forumwright.profile', $t->user->handle) }}" class="block truncate font-bold text-fw-text no-underline">{{ $t->user->display_name }}</a><span class="block text-[13px] text-fw-muted">{{ $t->role === 'owner' ? __('forumwright::courses.role_owner') : __('forumwright::courses.role_instructor') }}</span></span>
                    @if ($t->role !== 'owner')
                        <button type="button" wire:click="removeInstructor({{ $t->user_id }})" data-fw-confirm="{{ __('forumwright::courses.instructor_remove_confirm', ['name' => $t->user->display_name]) }}" data-fw-confirm-ok="{{ __('forumwright::courses.instructor_remove') }}" data-fw-confirm-danger class="min-h-11 px-2 text-sm font-bold text-fw-danger">{{ __('forumwright::courses.instructor_remove') }}</button>
                    @endif
                </li>
            @endforeach
        </ul>
        <form wire:submit="addInstructor" class="mt-3 flex flex-wrap gap-2.5">
            <label class="min-w-0 flex-[1_1_11rem]"><span class="sr-only">{{ __('forumwright::courses.instructor_handle') }}</span><input wire:model="instructor" placeholder="@handle" autocapitalize="none" autocomplete="off" class="fw-input !my-0"></label>
            <button class="fw-btn fw-btn-primary !min-h-11">{{ __('forumwright::courses.add_instructor') }}</button>
        </form>
        @error('instructor')<p class="fw-error" role="alert">{{ $message }}</p>@enderror
    </section>

    <section aria-labelledby="del-t" class="fw-card grid gap-3 p-5">
        @if ($outlook === null)
            <h2 id="del-t" class="text-lg font-extrabold text-fw-text">{{ __('forumwright::courses.delete_this') }}</h2>
            <p class="text-sm text-fw-muted">{{ __('forumwright::courses.delete_help') }}</p>
            <div><button type="button" wire:click="askDelete" class="min-h-11 rounded-full border-[1.5px] border-fw-danger px-5 font-bold text-fw-danger">{{ __('forumwright::courses.delete_open') }}</button></div>
        @elseif ($outlook['buyers'] > 0)
            <h2 id="del-t" class="text-lg font-extrabold text-fw-text">{{ __('forumwright::courses.delete_this') }}</h2>
            <div class="rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-100" role="status">
                <p class="font-bold">{{ trans_choice('forumwright::courses.delete_bought', $outlook['buyers'], ['count' => number_format($outlook['buyers'])]) }}</p>
                <p class="mt-1">{{ __('forumwright::courses.delete_bought_help') }}</p>
            </div>
            <p class="text-sm text-fw-muted">{{ __('forumwright::courses.delete_bought_way') }}</p>
            <div class="flex flex-wrap gap-2.5">
                @if ($course->isPublished())<button type="button" wire:click="togglePublish" data-fw-confirm="{{ trans_choice('forumwright::courses.unpublish_confirm', $course->students_count, ['count' => number_format($course->students_count)]) }}" data-fw-confirm-ok="{{ __('forumwright::courses.unpublish') }}" class="fw-btn fw-btn-primary">{{ __('forumwright::courses.delete_unpublish') }}</button>@endif
                <a href="{{ route('forumwright.courses.students', $course->slug) }}" class="fw-btn fw-btn-ghost no-underline">{{ __('forumwright::courses.delete_see_students') }}</a>
            </div>
        @else
            <h2 id="del-t" class="text-lg font-extrabold text-fw-text">{{ __('forumwright::courses.delete_sure', ['course' => $course->title]) }}</h2>
            <ul class="grid list-disc gap-1.5 ps-5 text-sm text-fw-text">
                @if ($outlook['students'] > 0)<li>{{ trans_choice('forumwright::courses.delete_students', $outlook['students'], ['count' => number_format($outlook['students'])]) }}@if ($outlook['through'] > 0) {{ trans_choice('forumwright::courses.delete_through', $outlook['through'], ['count' => number_format($outlook['through']), 'group' => $outlook['group']]) }}@endif</li>@endif
                <li>{{ __('forumwright::courses.delete_what') }}</li>
                <li>{{ __('forumwright::courses.delete_certificates') }}</li>
            </ul>
            @if ($outlook['minutes'] > 0)
                <p class="rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-100" role="status">{{ trans_choice('forumwright::courses.delete_paying', $outlook['minutes'], ['count' => $outlook['minutes']]) }}@if ($course->isPublished()) {{ __('forumwright::courses.delete_paying_more') }}@endif</p>
            @endif
            <form wire:submit="deleteCourse" class="grid gap-3">
                @if ($course->students_count > 0)
                    <label class="text-sm font-bold text-fw-text">{{ __('forumwright::courses.delete_type') }}<input wire:model="deleteName" autocomplete="off" class="fw-input text-base font-normal"></label>
                @endif
                @error('deleteName')<p class="fw-error" role="alert">{{ $message }}</p>@enderror
                <div class="flex flex-wrap justify-end gap-2.5">
                    <button type="button" wire:click="askDelete" class="fw-btn fw-btn-ghost">{{ __('forumwright::courses.delete_keep') }}</button>
                    <button @disabled($outlook['minutes'] > 0) class="min-h-11 rounded-full bg-[#b42318] px-5 font-bold text-white hover:bg-[#912018] disabled:opacity-50">{{ __('forumwright::courses.delete_now') }}</button>
                </div>
            </form>
        @endif
    </section>
</div>
