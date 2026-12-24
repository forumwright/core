<div class="mx-auto max-w-md">
    <div class="fw-card p-6 sm:p-8">
        <h1 class="text-2xl font-bold text-fw-text">{{ __('forumwright::auth.reset_title') }}</h1>
        <form wire:submit="resetPassword" novalidate>
            <label for="email" class="fw-label">{{ __('forumwright::auth.email') }}</label>
            <input id="email" type="email" wire:model="email" class="fw-input" autocomplete="email" required>
            @error('email') <p class="fw-error" role="alert">{{ $message }}</p> @enderror
            <label for="password" class="fw-label">{{ __('forumwright::auth.new_password') }}</label>
            <input id="password" type="password" wire:model="password" class="fw-input" autocomplete="new-password" required autofocus>
            <p class="fw-help">{{ __('forumwright::auth.password_help') }}</p>
            @error('password') <p class="fw-error" role="alert">{{ $message }}</p> @enderror
            <button type="submit" class="fw-btn fw-btn-primary mt-6 w-full" wire:loading.attr="disabled">{{ __('forumwright::auth.save_password') }}</button>
        </form>
    </div>
</div>
