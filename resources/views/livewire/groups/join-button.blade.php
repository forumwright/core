<div class="relative">
    @if ($state === 'active')
        <details class="relative" x-data x-on:click.outside="$el.removeAttribute('open')">
            <summary class="fw-btn fw-btn-ghost list-none">{{ __('forumwright::groups.joined') }} ▾</summary>
            <div class="fw-card absolute start-0 z-30 mt-1 w-48 sm:start-auto sm:end-0 p-1.5 shadow-xl">
                <button type="button" wire:click="leave" @unless ($onlyOwner) data-fw-confirm-danger data-fw-confirm="{{ $leaveWarning ?? __('forumwright::groups.leave_confirm') }}" data-fw-confirm-ok="{{ __('forumwright::ui.do_leave') }}" @endunless class="w-full rounded-lg px-3 py-2 text-start font-semibold text-fw-danger hover:bg-fw-bg">{{ __('forumwright::groups.leave') }}</button>
            </div>
        </details>
    @elseif ($state === 'pending')
        <details class="relative" x-data x-on:click.outside="$el.removeAttribute('open')">
            <summary class="fw-btn list-none bg-fw-bg text-fw-muted">{{ __('forumwright::groups.requested') }} ▾</summary>
            <div class="fw-card absolute start-0 z-30 mt-1 w-56 sm:start-auto sm:end-0 p-1.5 shadow-xl">
                <button type="button" wire:click="leave" class="min-h-11 w-full rounded-lg px-3 py-2 text-start font-semibold text-fw-text hover:bg-fw-bg">{{ __('forumwright::groups.take_back') }}</button>
            </div>
        </details>
    @elseif ($state === 'blocked')
        <span class="fw-btn bg-fw-bg text-fw-muted">{{ __('forumwright::groups.cannot_join') }}</span>
    @elseif ($asking)
        <form wire:submit="join" class="fw-card w-72 p-3 shadow-xl sm:absolute sm:end-0 sm:top-0 sm:z-30">
            <label for="join-answer" class="fw-label !mt-0">{{ __('forumwright::groups.answer_label') }}: {{ $question }}</label>
            <textarea id="join-answer" wire:model="answer" rows="2" maxlength="500" class="fw-input"></textarea>
            @error('answer')<p class="fw-error" role="alert">{{ $message }}</p>@enderror
            <div class="mt-2 flex gap-2"><button type="submit" class="fw-btn fw-btn-primary !min-h-9">{{ __('forumwright::groups.send_request') }}</button><button type="button" wire:click="$set('asking', false)" class="fw-btn fw-btn-quiet !min-h-9">{{ __('forumwright::groups.cancel') }}</button></div>
        </form>
    @else
        @php $private = \Forumwright\Models\Group::query()->whereKey($groupId)->value('visibility') === 'private'; @endphp
        <button type="button" wire:click="join" wire:loading.attr="disabled" @if ($gateLabel) data-fw-pays @endif class="fw-btn {{ $gateLabel ? 'fw-btn-primary' : ($private ? 'bg-fw-text text-fw-surface' : 'fw-btn-primary') }}">{{ $gateLabel ?? ($private ? __('forumwright::groups.ask_to_join') : __('forumwright::groups.join')) }}</button>
        @error('answer')<p class="fw-error" role="alert">{{ $message }}</p>@enderror
    @endif
</div>
