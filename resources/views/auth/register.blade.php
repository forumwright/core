<div class="mx-auto max-w-md">
    <div class="fw-card p-6 sm:p-8">
        @if (! $open)
            <h1 class="text-2xl font-bold text-fw-text">{{ __('forumwright::auth.registration_closed_title') }}</h1>
            <p class="mt-2">{{ __('forumwright::auth.registration_closed_help') }}</p>
            <a href="{{ route('login') }}" class="fw-btn fw-btn-primary mt-6 min-h-11 w-full">{{ __('forumwright::auth.sign_in') }}</a>
        @else
        <h1 class="text-2xl font-bold text-fw-text">{{ __('forumwright::auth.join_title') }}</h1>
        <form wire:submit="register" class="mt-2" novalidate>
            <label for="display_name" class="fw-label">{{ __('forumwright::members.display_name') }}</label>
            <input id="display_name" type="text" wire:model="display_name" class="fw-input" autocomplete="name" maxlength="80" required autofocus>
            @error('display_name') <p class="fw-error" role="alert">{{ $message }}</p> @enderror

            <label for="handle" class="fw-label">{{ __('forumwright::members.handle') }}</label>
            <div class="flex min-w-0 items-center gap-1">
                <span class="fw-muted" aria-hidden="true">@</span>
                <input id="handle" type="text" wire:model="handle" class="fw-input" autocomplete="username" autocapitalize="none" spellcheck="false" maxlength="30" aria-describedby="handle-help" required>
            </div>
            <p id="handle-help" class="fw-help">{{ __('forumwright::members.handle_help') }}</p>
            @error('handle') <p class="fw-error" role="alert">{{ $message }}</p> @enderror

            <label for="email" class="fw-label">{{ __('forumwright::auth.email') }}</label>
            <input id="email" type="email" wire:model="email" class="fw-input" autocomplete="email" required>
            @error('email') <p class="fw-error" role="alert">{{ $message }}</p> @enderror

            <label for="password" class="fw-label">{{ __('forumwright::auth.password') }}</label>
            <input id="password" type="password" wire:model="password" class="fw-input" autocomplete="new-password" aria-describedby="password-help" required>
            <p id="password-help" class="fw-help">{{ __('forumwright::auth.password_help') }}</p>
            @error('password') <p class="fw-error" role="alert">{{ $message }}</p> @enderror

            <div class="fw-hp" aria-hidden="true">
                <label for="website">Website</label>
                <input id="website" type="text" wire:model="website" tabindex="-1" autocomplete="off">
            </div>

            <button type="submit" class="fw-btn fw-btn-primary mt-6 w-full" wire:loading.attr="disabled">{{ __('forumwright::auth.create_account') }}</button>
        </form>
        <p class="mt-5 text-sm"><a href="{{ route('login') }}" class="underline">{{ __('forumwright::auth.have_account') }}</a></p>
        @endif
    </div>
</div>
