{{-- "Add a poll" in a composer (Livewire\Concerns\DraftsPoll). --}}
@if ($pollOn)
    <section class="fw-poll-editor mt-4 rounded-[18px] p-4" aria-labelledby="poll-ed">
        <div class="flex items-center justify-between gap-2">
            <h2 id="poll-ed" class="flex items-center gap-2 font-bold text-fw-text">@include('forumwright::polls.icon'){{ __('forumwright::polls.title') }}</h2>
            <button type="button" wire:click="togglePoll" class="fw-btn fw-btn-quiet !min-h-9 text-sm">{{ __('forumwright::polls.remove') }}</button>
        </div>
        <label for="poll-q" class="fw-label">{{ __('forumwright::polls.question') }}</label>
        <input id="poll-q" type="text" wire:model="pollQuestion" maxlength="200" class="fw-input font-semibold" placeholder="{{ __('forumwright::polls.question_ph') }}">
        @error('pollQuestion')<p class="fw-error" role="alert">{{ $message }}</p>@enderror
        <p class="fw-label">{{ __('forumwright::polls.options') }}</p>
        <ol class="grid gap-2">
            @foreach ($pollOptions as $i => $o)
                <li class="flex items-center gap-2" wire:key="po-{{ $i }}">
                    <span class="fw-poll-num inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-sm font-bold" aria-hidden="true">{{ $i + 1 }}</span>
                    <label class="sr-only" for="po-{{ $i }}">{{ __('forumwright::polls.option_n', ['n' => $i + 1]) }}</label>
                    <input id="po-{{ $i }}" type="text" wire:model="pollOptions.{{ $i }}" maxlength="120" class="fw-input" placeholder="{{ __('forumwright::polls.option_n', ['n' => $i + 1]) }}">
                    @if (count($pollOptions) > 2)<button type="button" wire:click="removePollOption({{ $i }})" class="fw-btn fw-btn-quiet !min-h-9 !px-2.5" aria-label="{{ __('forumwright::polls.remove_option', ['n' => $i + 1]) }}">✕</button>@endif
                </li>
            @endforeach
        </ol>
        @error('pollOptions')<p class="fw-error" role="alert">{{ $message }}</p>@enderror
        @if (count($pollOptions) < \Forumwright\Models\Poll::MAX_OPTIONS)
            <button type="button" wire:click="addPollOption" class="fw-btn fw-btn-ghost mt-2 !min-h-9 text-sm">+ {{ __('forumwright::polls.add_option') }}</button>
        @endif
        <div class="mt-4 grid gap-3 sm:grid-cols-2">
            <div class="grid gap-2">
                <label class="flex items-center gap-2.5 text-sm font-semibold text-fw-text"><input type="checkbox" wire:model.live="pollMultiple" class="size-4 accent-[var(--fw-accent)]">{{ __('forumwright::polls.multiple') }}</label>
                @if ($pollMultiple)
                    <label class="flex items-center gap-2 text-sm text-fw-muted">{{ __('forumwright::polls.up_to') }}
                        <select wire:model="pollMax" class="fw-input !w-auto !py-1.5">@for ($n = 2; $n <= max(2, count($pollOptions)); $n++)<option value="{{ $n }}">{{ $n }}</option>@endfor</select></label>
                @endif
                <label class="flex items-center gap-2.5 text-sm font-semibold text-fw-text"><input type="checkbox" wire:model="pollPublic" class="size-4 accent-[var(--fw-accent)]">{{ __('forumwright::polls.public') }}</label>
            </div>
            <label class="grid gap-1 text-sm font-semibold text-fw-text">{{ __('forumwright::polls.ends') }}
                <select wire:model="pollEnds" class="fw-input">@foreach (array_keys(\Forumwright\Polls\Polls::ENDS) as $e)<option value="{{ $e }}">{{ __('forumwright::polls.ends_'.($e === '' ? 'never' : $e)) }}</option>@endforeach</select></label>
        </div>
    </section>
@endif
