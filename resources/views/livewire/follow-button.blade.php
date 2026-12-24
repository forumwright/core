<div class="flex items-center gap-3">
    <button type="button" wire:click="toggle" wire:loading.attr="disabled"
        class="fw-btn {{ $following ? 'fw-btn-ghost' : 'fw-btn-primary' }}" aria-pressed="{{ $following ? 'true' : 'false' }}">
        {{ $following ? __('forumwright::members.following_button') : __('forumwright::members.follow') }}
    </button>
    <span class="sr-only" aria-live="polite">{{ trans_choice('forumwright::members.followers_count', $followers, ['count' => number_format($followers)]) }}</span>
</div>
