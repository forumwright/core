{{-- "It's you": the password, and with $step one of their second steps. $do names the row, so its errors show in it. --}}
@php $here = $open === $do; @endphp
<input type="text" name="username" value="{{ $me->email }}" autocomplete="username" readonly hidden>
<div>
    <label for="{{ $do }}-pw" class="mb-1.5 block font-bold text-fw-text">{{ __('forumwright::two_factor.password') }}</label>
    <input id="{{ $do }}-pw" type="password" name="password" required maxlength="1000" autocomplete="current-password" class="fw-input w-full sm:max-w-md" @if ($here) @error('password') aria-invalid="true" aria-describedby="{{ $do }}-pw-e" @enderror @endif>
    @if ($here) @error('password')<p id="{{ $do }}-pw-e" class="mt-1.5 text-sm font-semibold text-fw-danger">{{ $message }}</p>@enderror @endif
</div>
@if ($step)
    @php $kind = old('kind') === 'recovery' || ! $hasApp ? 'recovery' : 'app'; @endphp
    <div x-data="{ kind: '{{ $kind }}', done: false, pick(k) { this.kind = k; this.done = false; k !== 'passkey' && this.$nextTick(() => document.getElementById('{{ $do }}-code').focus()) } }"
        @if ($works && ! $hasApp && old('kind') !== 'recovery') x-init="window.isSecureContext && window.PublicKeyCredential && (kind = 'passkey')" @endif x-on:passkey-ready="done = true">
        <input type="hidden" name="kind" x-bind:value="kind" value="{{ $kind }}">
        <div x-show="kind !== 'passkey'">
            <label for="{{ $do }}-code" class="mb-1.5 block font-bold text-fw-text" x-text="kind === 'recovery' ? @js(__('forumwright::two_factor.recovery')) : @js(__('forumwright::two_factor.code'))">{{ __($kind === 'recovery' ? 'forumwright::two_factor.recovery' : 'forumwright::two_factor.code') }}</label>
            <input id="{{ $do }}-code" type="text" name="code" required maxlength="60" dir="ltr" autocapitalize="none" spellcheck="false" autocomplete="{{ $kind === 'recovery' ? 'off' : 'one-time-code' }}" inputmode="{{ $kind === 'recovery' ? 'text' : 'numeric' }}" x-bind:disabled="kind === 'passkey'" x-bind:inputmode="kind === 'recovery' ? 'text' : 'numeric'" x-bind:autocomplete="kind === 'recovery' ? 'off' : 'one-time-code'" class="fw-input w-full sm:max-w-md" aria-describedby="{{ $do }}-code-h" @if ($here) @error('code') aria-invalid="true" @enderror @endif>
            <p id="{{ $do }}-code-h" class="mt-1.5 text-sm text-fw-muted" x-text="kind === 'recovery' ? @js(__('forumwright::two_factor.recovery_help')) : @js(__('forumwright::two_factor.code_help'))">{{ __($kind === 'recovery' ? 'forumwright::two_factor.recovery_help' : 'forumwright::two_factor.code_help') }}</p>
        </div>
        @if ($works)
            <div x-cloak x-show="kind === 'passkey'">
                <input type="hidden" name="passkey" id="{{ $do }}-passkey" x-bind:disabled="kind !== 'passkey'">
                <p class="fw-pk-yes min-h-11" x-cloak x-show="done" role="status"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.500l4.500 4.500L19 7.500"/></svg>{{ __('forumwright::passkeys.confirmed') }}</p>
                <div x-show="! done">@include('forumwright::partials.passkey', ['label' => __('forumwright::passkeys.confirm'), 'class' => 'fw-btn fw-btn-ghost min-h-11 w-full gap-2.5 sm:w-auto', 'data' => ['ask' => route('forumwright.settings.two-factor.ask'), 'into' => '#'.$do.'-passkey']])</div>
            </div>
        @endif
        @if ($here) @error('code')<p class="mt-1.5 text-sm font-semibold text-fw-danger" role="alert">{{ $message }}</p>@enderror @endif
        <p class="flex flex-wrap gap-x-5">
            @if ($works)<button type="button" x-cloak x-show="kind !== 'passkey' && window.isSecureContext && !! window.PublicKeyCredential" class="min-h-11 text-start text-sm font-semibold text-fw-accent transition-colors hover:text-fw-text" x-on:click="pick('passkey')">{{ __('forumwright::passkeys.use_instead') }}</button>@endif
            @if ($hasApp)<button type="button" x-cloak x-show="kind !== 'app'" class="min-h-11 text-start text-sm font-semibold text-fw-accent transition-colors hover:text-fw-text" x-on:click="pick('app')">{{ __('forumwright::two_factor.use_app') }}</button>@endif
            <button type="button" x-cloak x-show="kind !== 'recovery'" class="min-h-11 text-start text-sm font-semibold text-fw-accent transition-colors hover:text-fw-text" x-on:click="pick('recovery')">{{ __($hasApp ? 'forumwright::two_factor.use_recovery' : 'forumwright::passkeys.use_recovery') }}</button>
        </p>
    </div>
@endif
