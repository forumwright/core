<div class="mx-auto max-w-2xl">
    <div class="fw-card p-6 sm:p-8">
        <h1 class="text-2xl font-extrabold text-fw-text">{{ __('forumwright::groups.create_title') }}</h1>
        <p class="mt-1 text-fw-muted">{{ __('forumwright::groups.create_help') }}</p>
        <form wire:submit="create" novalidate>
            <div class="mt-4 flex items-center gap-4">
                <span aria-hidden="true" class="grid size-16 shrink-0 place-items-center rounded-[18px] text-2xl font-extrabold text-white" style="background: {{ $color }}">{{ mb_strtoupper(mb_substr($name !== '' ? $name : 'G', 0, 1)) }}</span>
                <div class="min-w-0 flex-1">
                    <label for="g-name" class="fw-label !mt-0">{{ __('forumwright::groups.name') }}</label>
                    <input id="g-name" type="text" wire:model.live.debounce.400ms="name" maxlength="80" required class="fw-input">
                    @error('name')<p class="fw-error" role="alert">{{ $message }}</p>@enderror
                </div>
                <div><label for="g-color" class="fw-label !mt-0">{{ __('forumwright::groups.color') }}</label><input id="g-color" type="color" wire:model.live="color" class="h-11 w-16 cursor-pointer rounded-lg border border-fw-line bg-fw-surface p-1"></div>
            </div>
            <label for="g-tagline" class="fw-label">{{ __('forumwright::groups.tagline') }}</label>
            <input id="g-tagline" type="text" wire:model="tagline" maxlength="160" class="fw-input">
            <label for="g-about" class="fw-label">{{ __('forumwright::groups.about') }}</label>
            <textarea id="g-about" wire:model="about" rows="4" maxlength="5000" class="fw-input"></textarea>
            <label for="g-rules" class="fw-label">{{ __('forumwright::groups.rules') }}</label>
            <textarea id="g-rules" wire:model="rules" rows="3" maxlength="3000" class="fw-input"></textarea>
            <label for="g-topic" class="fw-label">{{ __('forumwright::groups.topic') }}</label>
            <input id="g-topic" type="text" wire:model="category" maxlength="40" class="fw-input" aria-describedby="g-topic-help">
            <p id="g-topic-help" class="fw-help">{{ __('forumwright::groups.topic_help') }}</p>
            <fieldset class="mt-4">
                <legend class="fw-label !mt-0">{{ __('forumwright::groups.who_can_join') }}</legend>
                <div class="grid gap-2.5 sm:grid-cols-2">
                    @foreach (['public', 'private'] as $v)
                        <label class="cursor-pointer rounded-2xl border-2 p-3.5 {{ $visibility === $v ? 'border-fw-accent bg-fw-accent-soft' : 'border-fw-line' }}">
                            <input type="radio" wire:model.live="visibility" value="{{ $v }}" class="sr-only">
                            <strong class="block text-fw-text">{{ __('forumwright::groups.'.$v) }}</strong>
                            <span class="text-sm text-fw-muted">{{ __('forumwright::groups.'.$v.'_help') }}</span>
                        </label>
                    @endforeach
                </div>
            </fieldset>
            @if ($visibility === 'private')
                <label for="g-q" class="fw-label">{{ __('forumwright::groups.join_question') }}</label>
                <input id="g-q" type="text" wire:model="join_question" maxlength="200" class="fw-input">
            @endif
            <button type="submit" class="fw-btn fw-btn-primary mt-6 w-full" wire:loading.attr="disabled">{{ __('forumwright::groups.create') }}</button>
        </form>
    </div>
</div>
