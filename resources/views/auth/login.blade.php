<div>
    @if ($askCode)
        <h1>{{ __('forumwright::auth.code_title') }}</h1>
        <p class="fw-way-sub">{{ __($recovery ? 'forumwright::auth.recovery_help' : 'forumwright::auth.code_help') }}</p>
        <form wire:submit="confirmCode" novalidate wire:key="code-{{ $recovery ? 'recovery' : 'app' }}">
            <label for="code" class="fw-label">{{ __($recovery ? 'forumwright::auth.recovery' : 'forumwright::auth.code') }}</label>
            <input id="code" type="text" wire:model="code" class="fw-input" autocomplete="{{ $recovery ? 'off' : 'one-time-code' }}" inputmode="{{ $recovery ? 'text' : 'numeric' }}" autocapitalize="none" spellcheck="false" dir="ltr" required x-init="$el.focus()" @error('code') aria-invalid="true" aria-describedby="code-error" @enderror>
            @include('forumwright::partials.way-error', ['for' => 'code'])
            <button type="submit" class="fw-btn fw-btn-primary mt-5 w-full" wire:loading.attr="disabled">{{ __('forumwright::auth.sign_in') }}</button>
        </form>
        <p class="fw-way-row">
            <button type="button" wire:click="otherCode" class="fw-way-link">{{ __($recovery ? 'forumwright::auth.use_app' : 'forumwright::auth.use_recovery') }}</button>
            <button type="button" wire:click="startOver" class="fw-way-link">{{ __('forumwright::auth.back_to_sign_in') }}</button>
        </p>
    @else
        <h1>{{ __('forumwright::auth.sign_in') }}</h1>
        <p class="fw-way-sub">{{ __($inside ? 'forumwright::auth.welcome_back' : 'forumwright::auth.for_members') }}</p>
        <form wire:submit="authenticate" novalidate>
            <label for="login" class="fw-label">{{ __('forumwright::auth.email_or_handle') }}</label>
            <input id="login" type="text" wire:model="login" class="fw-input" autocomplete="username" autocapitalize="none" spellcheck="false" maxlength="255" required autofocus @error('login') aria-invalid="true" aria-describedby="login-error" @enderror>
            @error('login')<p id="login-error" class="fw-error" role="alert"><x-fw::icon name="warning" :size="17" /><span>{{ $message }}@if ($guessed) <a class="underline" href="{{ route('password.request') }}">{{ __('forumwright::auth.forgot') }}</a>@endif</span></p>@enderror

            @include('forumwright::partials.password-field', ['id' => 'password', 'label' => __('forumwright::auth.password'), 'complete' => 'current-password'])

            <div class="fw-way-row">
                <label><input id="remember" type="checkbox" wire:model="remember" class="size-5 accent-fw-accent"> {{ __('forumwright::auth.remember') }}</label>
                <a href="{{ route('password.request') }}" class="fw-way-link">{{ __('forumwright::auth.forgot') }}</a>
            </div>
            <button type="submit" class="fw-btn fw-btn-primary w-full" wire:loading.attr="disabled">{{ __('forumwright::auth.sign_in') }}</button>
        </form>
        {{-- "or", and "Sign in with a passkey": here, from the passkeys' own work. --}}
        @if ($signUps)<p class="fw-way-alt">{{ __('forumwright::auth.new_here') }} <a href="{{ route('register') }}" class="fw-way-link">{{ __('forumwright::auth.join_link') }}</a></p>@endif
    @endif
</div>
