@extends('forumwright::layouts.app', ['title' => $title, 'noindex' => true])

@push('head')@vite('resources/css/two-factor.css')@endpush

@section('content')
    <div class="mx-auto max-w-3xl">
        @include('forumwright::settings.nav')
        <p class="mb-3"><a href="{{ route('forumwright.settings.email') }}" class="inline-flex min-h-11 items-center gap-1.5 font-semibold text-fw-accent no-underline transition-colors hover:text-fw-text"><svg class="rtl:-scale-x-100" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 6-6 6 6 6"/></svg>{{ __('forumwright::two_factor.back') }}</a></p>

        <section class="fw-card p-5 sm:p-6" aria-labelledby="tf-now">
            <div class="flex items-start gap-4">
                <span class="fw-tf-shield {{ $on ? 'is-on' : '' }}" aria-hidden="true"><svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3 5 6v5.5c0 4.4 2.9 7.7 7 9.5 4.1-1.8 7-5.1 7-9.5V6z"/>@if ($on)<path d="m9 12 2.2 2.2L15.2 10"/>@endif</svg></span>
                <div class="min-w-0 flex-1">
                    <h1 id="tf-now" class="flex flex-wrap items-center gap-x-3 gap-y-1 text-2xl font-extrabold text-fw-text">{{ $title }}<span class="fw-mail-chip {{ $on ? 'is-ok' : '' }}">{{ __($on ? 'forumwright::two_factor.on' : 'forumwright::two_factor.off') }}</span></h1>
                    <p class="mt-1 text-fw-muted">{{ __('forumwright::two_factor.help') }}</p>
                </div>
            </div>
            @if ($on)
                <div class="mt-5 grid gap-2 border-t border-fw-line pt-4">
                    @if (! $readable)
                        <p class="fw-mail-note rounded-2xl p-4">{{ __('forumwright::auth.code_unreadable') }}</p>
                    @elseif ($last)
                        <p class="fw-mail-note rounded-2xl p-4" role="note"><strong>{{ __('forumwright::two_factor.last_title') }}</strong><br>{{ trans_choice('forumwright::two_factor.last_text', $last, ['minutes' => $last]) }}</p>
                    @elseif ($left < 2)
                        <p class="fw-mail-note rounded-2xl p-4 font-semibold">{{ trans_choice('forumwright::two_factor.codes_left', $left) }}</p>
                    @else
                        <p class="flex flex-wrap items-center gap-x-3 gap-y-1 text-fw-text"><span class="fw-tf-left" aria-hidden="true">@for ($i = 0; $i < 8; $i++)<i class="{{ $i < $left ? 'is-left' : '' }}"></i>@endfor</span>{{ trans_choice('forumwright::two_factor.codes_left', $left) }}</p>
                    @endif
                    @if ($unsaved)<p class="fw-mail-note flex flex-wrap items-center gap-x-4 gap-y-2 rounded-2xl p-4"><span class="min-w-0 flex-1 basis-60 font-semibold">{{ __('forumwright::two_factor.saved_wait') }}</span><a href="{{ route('forumwright.settings.two-factor.saving') }}" class="fw-btn fw-btn-ghost min-h-11">{{ __('forumwright::two_factor.saved_look') }}</a></p>@endif
                    @if ($needed)<p class="text-sm text-fw-muted">{{ __(! $hasApp && $passkeys->count() === 1 ? 'forumwright::passkeys.only_admin'.($offered ? '' : '_app') : 'forumwright::two_factor.needed'.($offered || $passkeys->isNotEmpty() ? '' : '_app')) }}</p>@endif
                </div>
            @endif
        </section>

        @php
            $moved = $passkeys->reject->worksHere();
            $works = $passkeys->filter->worksHere()->isNotEmpty();
            // What each row on the page does, card by card: [title, rows].
            $rows = $on ? [
                [__('forumwright::passkeys.title'), $offered && $readable ? ['passkey'] : []],
                [__('forumwright::two_factor.app'), $readable ? ($hasApp ? ['move', ...($appMayGo ? ['app_off'] : [])] : ['turn_on']) : []],
                [__('forumwright::two_factor.codes'), $readable ? ['new_codes'] : []],
                [null, $readable && ! $needed ? ['turn_off'] : []],
            ] : [[$offered ? __('forumwright::passkeys.choose') : null, [...($offered ? ['passkey'] : []), 'turn_on']]];
        @endphp
        @if (! $hasPassword)
            <p class="fw-card mt-5 p-5 text-fw-text sm:p-6">{{ __('forumwright::two_factor.no_password') }}</p>
        @else
        @if ($moved->isNotEmpty())<p class="fw-mail-note mt-5 rounded-2xl p-4"><strong>{{ __('forumwright::passkeys.'.($site ? 'moved' : 'off').'_title') }}</strong><br>{{ __('forumwright::passkeys.'.($site ? ($offered ? 'moved' : 'moved_only') : 'off')) }}</p>@endif
        @foreach ($rows as $n => [$heading, $dos])
            @continue($dos === [] && ! ($on && $n === 0 && $passkeys->isNotEmpty()))
            @if ($heading)<h2 class="fw-tf-h">{{ $heading }}</h2>@endif
            <div class="fw-card fw-tf-list {{ $heading ? '' : 'mt-5' }}">
                @if ($on && $n === 0)
                    @foreach ($passkeys as $p)@include('forumwright::settings.partials.passkey-row', ['p' => $p, 'mayGo' => in_array($p->id, $removable, true)])@endforeach
                @endif
                @foreach ($dos as $do)@include('forumwright::settings.partials.two-factor-row', ['do' => $do])@endforeach
            </div>
            @if ($on && $n === 0 && $works && ! $hasApp && ! $wide)<p class="mt-2 px-1 text-sm text-fw-muted">{{ __('forumwright::passkeys.only_here') }}</p>@endif
        @endforeach
        @endif
    </div>
@endsection
