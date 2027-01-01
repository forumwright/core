<div class="relative">
    <details x-data x-on:click.outside="$el.removeAttribute('open')">
        <summary class="fw-btn fw-btn-ghost list-none" aria-label="{{ __('forumwright::members.more') }}"><x-fw::icon name="more" :size="20" class="inline-block align-middle" /></summary>
        <div class="fw-card absolute end-0 z-30 mt-2 flex w-56 flex-col p-1.5 shadow-xl">
            <button type="button" x-on:click="navigator.clipboard?.writeText(location.href)" class="rounded-lg px-3 py-2.5 text-start font-semibold text-fw-text hover:bg-fw-bg">{{ __('forumwright::members.copy_link') }}</button>
            <button type="button" wire:click="$set('reporting', true)" class="rounded-lg px-3 py-2.5 text-start font-semibold text-fw-text hover:bg-fw-bg">{{ __('forumwright::members.report_profile') }}</button>
            @include('forumwright::partials.mute-button', ['kind' => 'person', 'value' => $userId, 'label' => __('forumwright::members.mute')])
            <button type="button" wire:click="toggleBlock" @if (! $blocked) data-fw-confirm-danger data-fw-confirm="{{ __('forumwright::members.block_confirm') }}" data-fw-confirm-ok="{{ __('forumwright::ui.do_block') }}" @endif class="rounded-lg px-3 py-2.5 text-start font-semibold text-fw-danger hover:bg-fw-bg">{{ $blocked ? __('forumwright::members.unblock') : __('forumwright::members.block') }}</button>
        </div>
    </details>
    @if ($reporting)
        <form wire:submit="report" class="fw-card absolute end-0 z-40 mt-2 w-72 p-4 shadow-xl">
            <label for="profile-reason" class="fw-label !mt-0">{{ __('forumwright::messages.report_why') }}</label>
            <select id="profile-reason" wire:model="reason" class="fw-input">
                @foreach (\Forumwright\Models\Report::REASONS as $r)<option value="{{ $r }}">{{ __('forumwright::messages.reason_'.$r) }}</option>@endforeach
            </select>
            @error('reason')<p class="mt-2 text-sm font-semibold text-fw-danger" role="alert">{{ $message }}</p>@enderror
            <div class="mt-3 flex gap-2">
                <button type="submit" class="fw-btn fw-btn-primary">{{ __('forumwright::messages.send_report') }}</button>
                <button type="button" wire:click="$set('reporting', false)" class="fw-btn fw-btn-quiet">{{ __('forumwright::messages.cancel') }}</button>
            </div>
        </form>
    @endif
    @if ($reported)
        <p class="fw-status absolute end-0 z-40 mt-2 w-64 shadow-lg" role="status">{{ __('forumwright::messages.reported') }}</p>
    @endif
</div>
