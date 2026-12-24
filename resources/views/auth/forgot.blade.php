<div class="mx-auto max-w-md">
    <div class="fw-card p-6 sm:p-8">
        <h1 class="text-2xl font-bold text-fw-text">{{ __('forumwright::auth.forgot_title') }}</h1>
        @if ($sent)
            <p class="fw-status mt-4" role="status">{{ __('forumwright::auth.reset_sent') }}</p>
        @else
            <p class="mt-2 fw-muted">{{ __('forumwright::auth.forgot_help') }}</p>
            <form wire:submit="send" novalidate>
                <label for="email" class="fw-label">{{ __('forumwright::auth.email') }}</label>
                <input id="email" type="email" wire:model="email" class="fw-input" autocomplete="email" required autofocus>
                @error('email') <p class="fw-error" role="alert">{{ $message }}</p> @enderror
                <button type="submit" class="fw-btn fw-btn-primary mt-6 w-full" wire:loading.attr="disabled">{{ __('forumwright::auth.send_link') }}</button>
            </form>
        @endif
        <p class="mt-5 text-sm"><a href="{{ route('login') }}" class="underline">{{ __('forumwright::auth.back_to_sign_in') }}</a></p>
    </div>
</div>
