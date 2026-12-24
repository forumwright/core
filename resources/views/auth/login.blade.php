<div class="mx-auto max-w-md">
    <div class="fw-card p-6 sm:p-8">
        @if ($askCode)
            <h1 class="text-2xl font-bold text-fw-text">{{ __('forumwright::auth.code_title') }}</h1>
            <p class="mt-2 text-fw-muted">{{ __($recovery ? 'forumwright::auth.recovery_help' : 'forumwright::auth.code_help') }}</p>
            <form wire:submit="confirmCode" class="mt-2" novalidate wire:key="code-{{ $recovery ? 'recovery' : 'app' }}">
                <label for="code" class="fw-label">{{ __($recovery ? 'forumwright::auth.recovery' : 'forumwright::auth.code') }}</label>
                <input id="code" type="text" wire:model="code" class="fw-input" autocomplete="{{ $recovery ? 'off' : 'one-time-code' }}" inputmode="{{ $recovery ? 'text' : 'numeric' }}" autocapitalize="none" spellcheck="false" dir="ltr" required x-init="$el.focus()">
                @error('code') <p class="fw-error" role="alert">{{ $message }}</p> @enderror

                <button type="submit" class="fw-btn fw-btn-primary mt-6 min-h-11 w-full" wire:loading.attr="disabled">{{ __('forumwright::auth.sign_in') }}</button>
            </form>
            <p class="mt-3 flex flex-wrap justify-between gap-x-4 text-sm">
                <button type="button" wire:click="otherCode" class="min-h-11 text-start text-fw-accent underline">{{ __($recovery ? 'forumwright::auth.use_app' : 'forumwright::auth.use_recovery') }}</button>
                <button type="button" wire:click="startOver" class="min-h-11 text-start text-fw-accent underline">{{ __('forumwright::auth.back_to_sign_in') }}</button>
            </p>
        @else
            <h1 class="text-2xl font-bold text-fw-text">{{ __('forumwright::auth.sign_in') }}</h1>
            <form wire:submit="authenticate" class="mt-2" novalidate>
                <label for="login" class="fw-label">{{ __('forumwright::auth.email_or_handle') }}</label>
                <input id="login" type="text" wire:model="login" class="fw-input" autocomplete="username" autocapitalize="none" spellcheck="false" required autofocus>
                @error('login')
                    <p class="fw-error" role="alert">{{ $message }}@if ($guessed) <a class="underline" href="{{ route('password.request') }}">{{ __('forumwright::auth.forgot') }}</a>@endif</p>
                @enderror

                <label for="password" class="fw-label">{{ __('forumwright::auth.password') }}</label>
                <input id="password" type="password" wire:model="password" class="fw-input" autocomplete="current-password" required>
                @error('password') <p class="fw-error" role="alert">{{ $message }}</p> @enderror

                <label class="mt-4 flex items-center gap-2 text-fw-text">
                    <input type="checkbox" wire:model="remember" class="size-4 accent-fw-accent"> {{ __('forumwright::auth.remember') }}
                </label>

                <button type="submit" class="fw-btn fw-btn-primary mt-6 min-h-11 w-full" wire:loading.attr="disabled">{{ __('forumwright::auth.sign_in') }}</button>
            </form>
            <p class="mt-5 flex flex-wrap justify-between gap-2 text-sm">
                <a href="{{ route('password.request') }}" class="underline">{{ __('forumwright::auth.forgot') }}</a>
                @if (app(\Forumwright\Access\Approvals::class)->signUpsOpen())
                    <a href="{{ route('register') }}" class="underline">{{ __('forumwright::auth.no_account') }}</a>
                @endif
            </p>
        @endif
    </div>
</div>
