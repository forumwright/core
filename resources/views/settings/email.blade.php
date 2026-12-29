@extends('forumwright::layouts.app', ['title' => __('forumwright::members.email_title'), 'noindex' => true])

@section('content')
    <div class="mx-auto max-w-3xl">
        @include('forumwright::settings.nav')
        <div class="mb-4">
            <h1 class="text-2xl font-extrabold text-fw-text">{{ __('forumwright::members.email_title') }}</h1>
            <p class="mt-1 text-fw-muted">{{ __('forumwright::members.email_help') }}</p>
        </div>

        <section class="fw-card p-5 sm:p-6" aria-labelledby="e-now">
            <h2 id="e-now" class="text-sm font-bold text-fw-muted">{{ __('forumwright::members.email_now') }}</h2>
            <p class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-2">
                <span class="min-w-0 text-lg font-bold text-fw-text" style="overflow-wrap:anywhere"><bdi dir="ltr">{{ $me->email }}</bdi></span>
                @if ($me->email_problem === 'gone')
                    <span class="fw-mail-chip is-bad">{{ __('forumwright::members.email_bounces') }}</span>
                @elseif (! $me->hasVerifiedEmail())
                    <span class="fw-mail-chip">{{ __('forumwright::members.email_not_confirmed') }}</span>
                @else
                    <span class="fw-mail-chip is-ok">{{ __('forumwright::members.email_works') }}</span>
                @endif
            </p>
            @if ($me->pending_email)
                <div class="fw-mail-note mt-4 flex flex-wrap items-center gap-x-4 gap-y-3 rounded-2xl p-4">
                    <p class="min-w-0 flex-1 basis-60" style="overflow-wrap:anywhere">{{ __('forumwright::members.email_waiting', ['email' => $me->pending_email]) }}</p>
                    <form method="POST" action="{{ route('forumwright.settings.email.cancel') }}">@csrf<button type="submit" class="fw-btn fw-btn-ghost">{{ __('forumwright::members.email_waiting_cancel') }}</button></form>
                </div>
            @endif
        </section>

        <section class="fw-card mt-5 p-5 sm:p-6" aria-labelledby="e-new">
            <h2 id="e-new" class="text-lg font-bold text-fw-text">{{ __('forumwright::members.email_change') }}</h2>
            <form method="POST" action="{{ route('forumwright.settings.email.store') }}" class="mt-4 grid gap-4">
                @csrf
                <div>
                    <label for="new-email" class="mb-1.5 block font-bold text-fw-text">{{ __('forumwright::members.email_new') }}</label>
                    <input id="new-email" type="email" name="email" value="{{ old('email') }}" required maxlength="255" autocomplete="email" class="fw-input w-full sm:max-w-md" @error('email') aria-invalid="true" aria-describedby="new-email-e" @enderror>
                    @error('email')<p id="new-email-e" class="mt-1.5 text-sm font-semibold text-fw-danger">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="new-email-pw" class="mb-1.5 block font-bold text-fw-text">{{ __('forumwright::members.email_password') }}</label>
                    <input id="new-email-pw" type="password" name="password" required autocomplete="current-password" class="fw-input w-full sm:max-w-md" aria-describedby="new-email-pw-h">
                    <p id="new-email-pw-h" class="mt-1.5 text-sm text-fw-muted">{{ __('forumwright::members.email_password_help') }}</p>
                    @error('password')<p class="mt-1 text-sm font-semibold text-fw-danger">{{ $message }}</p>@enderror
                </div>
                <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                    <button type="submit" class="fw-btn fw-btn-primary">{{ __('forumwright::members.email_send') }}</button>
                    <span class="min-w-0 flex-1 basis-60 text-sm text-fw-muted">{{ __('forumwright::members.email_send_help') }}</span>
                </div>
            </form>
        </section>

        @php $twoFactor = app(\Forumwright\Access\TwoFactor::class)->on($me); $keys = app(\Forumwright\Passkeys\Passkeys::class)->of($me)->count(); @endphp
        <section class="fw-card mt-5 p-5 sm:p-6" aria-labelledby="p-new">
            <h2 id="p-new" class="text-lg font-bold text-fw-text">{{ __('forumwright::members.password_change') }}</h2>
            <p class="mt-1 text-fw-muted">{{ __('forumwright::members.password_help') }}</p>
            <form method="POST" action="{{ route('forumwright.settings.password.store') }}" class="mt-4 grid gap-4">
                @csrf
                <input type="text" name="username" value="{{ $me->email }}" autocomplete="username" readonly hidden>
                <div>
                    <label for="pw-now" class="mb-1.5 block font-bold text-fw-text">{{ __('forumwright::members.password_now') }}</label>
                    <input id="pw-now" type="password" name="current_password" required maxlength="1000" autocomplete="current-password" class="fw-input w-full sm:max-w-md" aria-describedby="pw-now-h" @error('current_password') aria-invalid="true" @enderror>
                    <p id="pw-now-h" class="mt-1.5 text-sm text-fw-muted">{{ __('forumwright::members.password_now_help') }}</p>
                    @error('current_password')<p class="mt-1 text-sm font-semibold text-fw-danger">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="pw-new" class="mb-1.5 block font-bold text-fw-text">{{ __('forumwright::auth.new_password') }}</label>
                    <input id="pw-new" type="password" name="new_password" required minlength="10" maxlength="1000" autocomplete="new-password" class="fw-input w-full sm:max-w-md" aria-describedby="pw-new-h" @error('new_password') aria-invalid="true" @enderror>
                    <p id="pw-new-h" class="mt-1.5 text-sm text-fw-muted">{{ __('forumwright::auth.password_help') }}</p>
                    @error('new_password')<p class="mt-1 text-sm font-semibold text-fw-danger">{{ $message }}</p>@enderror
                </div>
                @if ($keys)<p class="text-sm text-fw-muted">{{ trans_choice('forumwright::passkeys.still', $keys, ['count' => $keys]) }} <a href="{{ route('forumwright.settings.two-factor') }}" class="font-semibold text-fw-accent underline">{{ __('forumwright::passkeys.look') }}</a></p>@endif
                <div><button type="submit" class="fw-btn fw-btn-primary">{{ __('forumwright::members.password_change') }}</button></div>
            </form>
        </section>

        @if ($twoFactor || app(\Forumwright\Access\TwoFactor::class)->mayTurnOn())
        <section class="fw-card mt-5 flex flex-wrap items-center gap-x-4 gap-y-3 p-5 sm:p-6" aria-labelledby="tf-h">
            <div class="min-w-0 flex-1 basis-60">
                <h2 id="tf-h" class="flex flex-wrap items-center gap-x-3 gap-y-1 text-lg font-bold text-fw-text">{{ app(\Forumwright\Access\TwoFactor::class)->title($me) }}<span class="fw-mail-chip {{ $twoFactor ? 'is-ok' : '' }}">{{ __($twoFactor ? 'forumwright::two_factor.on' : 'forumwright::two_factor.off') }}</span></h2>
                <p class="mt-1 text-fw-muted">{{ __('forumwright::two_factor.help') }}</p>
            </div>
            <a href="{{ route('forumwright.settings.two-factor') }}" class="fw-btn fw-btn-ghost min-h-11">{{ __($twoFactor ? 'forumwright::two_factor.manage' : 'forumwright::two_factor.set_up') }}</a>
        </section>
        @endif
    </div>
@endsection
