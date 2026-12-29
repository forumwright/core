@extends('forumwright::layouts.app', ['title' => $title, 'noindex' => true])

@push('head')@vite('resources/css/two-factor.css')@endpush

@section('content')
    <div class="mx-auto max-w-3xl">
        @include('forumwright::settings.nav')
        <section class="fw-card p-5 sm:p-8" aria-labelledby="pk-new">
            <div class="fw-pk-hero" x-data="{ there: false }" x-on:passkey-there="there = true">
                <span class="fw-pk-ring" aria-hidden="true"><svg width="52" height="52" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 11a6 6 0 0 1 12 0v2M9 20c.8-2 1-4.500 1-8.500a2 2 0 0 1 4 0c0 4-.2 6.500-1 9M6 15c0 1.500-.2 2.500-.6 3.500M17.700 17c-.1 1-.3 2-.6 3"/></svg></span>
                <h1 id="pk-new" class="text-2xl font-extrabold text-fw-text">{{ __('forumwright::passkeys.device_title') }}</h1>
                <p class="max-w-md text-fw-muted">{{ __('forumwright::passkeys.device_help') }}</p>
                @error('passkey')<p class="fw-error" role="alert">{{ $message }}</p>@enderror
                <form id="pk-form" method="POST" action="{{ route('forumwright.settings.two-factor.passkey-save') }}" class="w-full sm:w-auto" x-data x-on:passkey-ready="$el.submit()">
                    @csrf
                    <input type="hidden" name="setup" value="{{ $setup }}">
                    <input type="hidden" name="answer" id="pk-answer">
                    @include('forumwright::partials.passkey', ['label' => __('forumwright::passkeys.create'), 'class' => 'fw-btn fw-btn-primary min-h-11 w-full gap-2.5 sm:w-auto sm:min-w-64', 'data' => ['options' => $ask, 'into' => '#pk-answer']])
                    <p class="fw-pk-cannot fw-mail-note rounded-2xl p-4">{{ __('forumwright::passkeys.unsupported') }}</p>
                </form>
                <form method="POST" action="{{ route('forumwright.settings.two-factor.cancel') }}" class="w-full sm:w-auto">@csrf<button type="submit" class="fw-btn fw-btn-ghost min-h-11 w-full sm:min-w-64" :class="{ 'fw-btn-ghost': ! there, 'fw-btn-primary': there }"><span x-show="! there">{{ __('forumwright::two_factor.cancel') }}</span><span x-show="there" x-cloak>{{ __('forumwright::passkeys.back_to_list') }}</span></button></form>
            </div>
        </section>
    </div>
@endsection
