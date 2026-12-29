@php
    $first = $do === 'passkey' && ! $on;
    [$title, $help, $to] = match ($do) {
        'passkey' => ['passkeys.add', $first ? 'passkeys.first_help' : 'passkeys.add_help', 'passkey'],
        'turn_on' => $on ? ['two_factor.app_too', 'two_factor.app_too_help', 'turn-on'] : ['two_factor.turn_on', 'two_factor.turn_on_help', 'turn-on'],
        default => ['two_factor.'.$do, 'two_factor.'.$do.'_help', str_replace('_', '-', $do)],
    };
    $off = in_array($do, ['turn_off', 'app_off'], true);
@endphp
<details name="two-factor" @if ($open === $do) open @endif>
    <summary>
        <span class="fw-tf-icon {{ $off ? 'is-off' : '' }}" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">@switch($do)
            @case('new_codes')<path d="M9 6h11M9 12h11M9 18h11M4.5 6h.01M4.5 12h.01M4.5 18h.01"/>@break
            @case('turn_off') @case('app_off')<path d="M12 4v8M7.5 6.8a7.5 7.5 0 1 0 9 0"/>@break
            @case('passkey')@if ($first)<circle cx="8.5" cy="8.5" r="4.5"/><path d="M12 12l8 8M16.5 16.5l2.5-2.5M19 19l1.8-1.8"/>@else<path d="M12 5v14M5 12h14"/>@endif @break
            @default<rect x="7" y="3" width="10" height="18" rx="2.5"/><path d="M11 17.5h2"/>
        @endswitch</svg></span>
        <span class="min-w-0 flex-1"><b>{{ __('forumwright::'.$title) }}@if ($first) <span class="fw-mail-chip is-ok">{{ __('forumwright::passkeys.easiest') }}</span>@endif</b><small>{{ __('forumwright::'.$help) }}</small></span>
        <svg class="fw-tf-more" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
    </summary>
    <form method="POST" action="{{ route('forumwright.settings.two-factor.'.$to) }}" class="grid gap-4" x-on:submit="sent = true" x-on:pageshow.window="sent = false" x-data="{ sent: false }">
        @csrf
        @if ($first)<p class="fw-mail-note rounded-2xl p-4"><strong>{{ __('forumwright::passkeys.first_warning_title') }}</strong><br>{{ __('forumwright::passkeys.first_warning') }}</p>@endif
        @if ($do === 'turn_off')
            <div class="fw-mail-note rounded-2xl p-4"><strong>{{ __('forumwright::two_factor.turn_off_list') }}</strong>
                <ul class="fw-pk-all mt-2">
                    @if ($hasApp)<li>{{ __('forumwright::two_factor.turn_off_app') }}</li>@endif
                    @foreach ($passkeys as $rowKey)<li>{{ __('forumwright::two_factor.turn_off_passkey', ['name' => $rowKey->name]) }}</li>@endforeach
                    @if ($left)<li>{{ trans_choice('forumwright::two_factor.turn_off_codes', $left) }}</li>@endif
                </ul>
            </div>
        @endif
        @include('forumwright::settings.partials.prove', ['step' => $on && $do !== 'app_off' && ! ($last && $do !== 'turn_off')])
        @if (in_array($do, ['move', 'turn_off'], true))<p class="text-sm text-fw-muted">{{ __('forumwright::two_factor.signs_out') }}</p>@endif
        <div><button type="submit" x-bind:disabled="sent" class="fw-btn {{ $off ? 'bg-fw-danger font-bold text-fw-on-danger hover:opacity-90' : 'fw-btn-primary' }} min-h-11 w-full sm:w-auto">{{ __(in_array($do, ['new_codes', 'turn_off', 'app_off'], true) ? 'forumwright::two_factor.'.$do.'_button' : 'forumwright::passkeys.continue') }}</button></div>
    </form>
</details>
