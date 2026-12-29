<div>
    @if ($askCode)
        <h1>{{ __($passkey ? 'forumwright::passkeys.step_title' : 'forumwright::auth.code_title') }}</h1>
        @if ($fileStays)<p class="fw-mail-note my-4 rounded-2xl p-4" role="alert">{{ __('forumwright::auth.reset_file_stays') }}</p>@endif
        @if ($apart !== '')<p class="fw-mail-note my-4 rounded-2xl p-4">{{ __('forumwright::passkeys.step_'.$apart) }}</p>@endif
        @if ($passkey)
            <p class="fw-way-sub">{{ __('forumwright::passkeys.step_help') }}</p>
            <div class="fw-passkey-first mt-6" wire:key="passkey-step">
                @include('forumwright::partials.passkey', ['label' => __('forumwright::passkeys.use'), 'class' => 'fw-btn fw-btn-primary w-full gap-2.5', 'data' => ['ask' => route('forumwright.passkey.ask'), 'send' => route('forumwright.passkey.sign-in'), 'with' => ['step' => true]]])
                <p class="fw-or">{{ __('forumwright::passkeys.or_code') }}</p>
            </div>
        @endif
        {{-- The app's code goes off by itself with its sixth digit, typed or filled in, once: on an iPhone the keyboard for numbers has no
             return key, and Safari takes the first tap on the button for itself. Never a second time, and never a recovery code. --}}
        <div wire:key="code-{{ $recovery ? 'recovery' : 'app' }}" x-data="{ sent: false }">
        <p id="code-help" class="fw-way-sub">{{ $passkey && $recovery ? '' : __($recovery ? 'forumwright::auth.recovery_help' : 'forumwright::auth.code_help') }}@unless ($recovery) <span x-show="! sent">{{ __('forumwright::auth.code_goes') }}</span>@endunless</p>
        <form wire:submit="confirmCode" novalidate>
            <label for="code" class="fw-label">{{ __($recovery ? 'forumwright::auth.recovery' : 'forumwright::auth.code') }}</label>
            <input id="code" type="text" wire:model="code" class="fw-input" autocomplete="{{ $recovery ? 'off' : 'one-time-code' }}" inputmode="{{ $recovery ? 'text' : 'numeric' }}" autocapitalize="none" spellcheck="false" dir="ltr" required @unless ($passkey) x-init="$el.focus()" @endunless aria-describedby="code-help @error('code') code-error @enderror" @error('code') aria-invalid="true" @enderror
                @unless ($recovery) x-on:input="if (! sent && /^\d{6}$/.test($el.value.replace(/\s/g, ''))) { sent = true; $nextTick(() => $refs.go.click()) }" @endunless>
            @include('forumwright::partials.way-error', ['for' => 'code'])
            <button type="submit" x-ref="go" class="fw-btn {{ $passkey ? 'fw-btn-ghost' : 'fw-btn-primary' }} mt-5 w-full" wire:loading.attr="disabled">{{ __('forumwright::auth.sign_in') }}</button>
            <p role="status" class="sr-only"><span wire:loading wire:target="confirmCode">{{ __('forumwright::auth.code_checking') }}</span></p>
        </form>
        </div>
        <p class="fw-way-row">
            @if ($app)<button type="button" wire:click="otherCode" class="fw-way-link">{{ __($recovery ? 'forumwright::auth.use_app' : 'forumwright::auth.use_recovery') }}</button>@endif
            <button type="button" wire:click="startOver" class="fw-way-link">{{ __('forumwright::auth.back_to_sign_in') }}</button>
        </p>
        @if ($recovery)<p class="fw-way-sub mt-3">{{ __('forumwright::auth.no_codes'.($owner ? '_owner' : ''), ['file' => \Forumwright\Access\ResetSecondStep::FILE]) }}</p>@endif
    @else
        <h1>{{ __('forumwright::auth.sign_in') }}</h1>
        <p class="fw-way-sub">{{ __($inside ? 'forumwright::auth.welcome_back' : 'forumwright::auth.for_members') }}</p>
        <form wire:submit="authenticate" novalidate>
            <label for="login" class="fw-label">{{ __('forumwright::auth.email_or_handle') }}</label>
            <input id="login" type="text" wire:model="login" class="fw-input" autocomplete="username webauthn" autocapitalize="none" spellcheck="false" maxlength="255" required autofocus @error('login') aria-invalid="true" aria-describedby="login-error" @enderror>
            @error('login')<p id="login-error" class="fw-error" role="alert"><x-fw::icon name="warning" :size="17" /><span>{{ $message }}@if ($guessed) <a class="underline" href="{{ route('password.request') }}">{{ __('forumwright::auth.forgot') }}</a>@endif</span></p>@enderror

            @include('forumwright::partials.password-field', ['id' => 'password', 'label' => __('forumwright::auth.password'), 'complete' => 'current-password'])

            <div class="fw-way-row">
                <label><input id="remember" type="checkbox" wire:model="remember" class="size-5 accent-fw-accent"> {{ __('forumwright::auth.remember') }}</label>
                <a href="{{ route('password.request') }}" class="fw-way-link">{{ __('forumwright::auth.forgot') }}</a>
            </div>
            <button type="submit" class="fw-btn fw-btn-primary w-full" wire:loading.attr="disabled">{{ __('forumwright::auth.sign_in') }}</button>
        </form>
        @if ($withPasskeys)
            <div class="fw-passkey-last" wire:key="passkey-alone">
                <p class="fw-or">{{ __('forumwright::passkeys.or') }}</p>
                @include('forumwright::partials.passkey', ['label' => __('forumwright::passkeys.sign_in'), 'class' => 'fw-btn fw-btn-ghost w-full gap-2.5', 'data' => ['ask' => route('forumwright.passkey.ask'), 'send' => route('forumwright.passkey.sign-in'), 'suggest' => '#login', 'remember' => '#remember']])
            </div>
        @endif
        @if ($signUps)<p class="fw-way-alt">{{ __('forumwright::auth.new_here') }} <a href="{{ route('register') }}" class="fw-way-link">{{ __('forumwright::auth.join_link') }}</a></p>@endif
    @endif
</div>
