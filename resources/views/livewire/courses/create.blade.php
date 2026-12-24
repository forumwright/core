<div class="mx-auto max-w-2xl">
    <section class="relative overflow-hidden rounded-[24px] px-6 pt-8 pb-10 text-white shadow-[0_18px_40px_-20px_rgba(13,27,61,.6)]" style="background: radial-gradient(120% 150% at 92% 0%, #2b59c3 0%, #16264d 55%, #0b1530 100%)">
        <p class="text-xs font-extrabold tracking-[.08em] text-[#9fb6ff] uppercase">{{ __('forumwright::courses.courses') }}</p>
        <h1 class="mt-1.5 text-3xl font-extrabold">{{ __('forumwright::courses.new_course') }}</h1>
        <p class="mt-2 text-white/85">{{ __('forumwright::courses.new_help') }}</p>
    </section>
    <form wire:submit="create" class="fw-card -mt-5 mx-3 grid gap-1 p-6 sm:mx-6">
        <label for="nc-title" class="fw-label !mt-0">{{ __('forumwright::courses.field_title') }}</label>
        <input id="nc-title" wire:model="title" maxlength="120" required autofocus class="fw-input text-lg font-bold" placeholder="{{ __('forumwright::courses.title_placeholder') }}">
        @error('title')<p class="fw-error" role="alert">{{ $message }}</p>@enderror
        <label for="nc-pitch" class="fw-label">{{ __('forumwright::courses.field_pitch') }}</label>
        <input id="nc-pitch" wire:model="pitch" maxlength="300" class="fw-input" placeholder="{{ __('forumwright::courses.pitch_placeholder') }}">
        <p class="fw-help">{{ __('forumwright::courses.new_after') }}</p>
        <div class="mt-4 flex justify-end"><button class="fw-btn fw-btn-primary" wire:loading.attr="disabled">{{ __('forumwright::courses.create') }}</button></div>
    </form>
</div>
