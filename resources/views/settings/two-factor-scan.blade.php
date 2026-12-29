@extends('forumwright::layouts.app', ['title' => $title, 'noindex' => true])

@php $w = $first ? 'scan_first' : 'scan'; @endphp
@push('head')@vite('resources/css/two-factor.css')@endpush

@section('content')
    <div class="mx-auto max-w-3xl">
        @include('forumwright::settings.nav')
        <section class="fw-card p-5 sm:p-8" aria-labelledby="tf-scan">
            <h1 id="tf-scan" class="text-2xl font-extrabold text-fw-text">{{ __("forumwright::two_factor.{$w}_title") }}</h1>
            @unless ($first)<p class="fw-tf-safe mt-3">{{ __('forumwright::two_factor.scan_old_works') }}</p>@endunless
            <div class="fw-tf-scan mt-5">
                <div class="fw-tf-qr"><img src="{{ $qr }}" alt="{{ __("forumwright::two_factor.{$w}_help") }}" width="208" height="208"></div>
                <div class="min-w-0">
                    <p class="text-fw-text">{{ __("forumwright::two_factor.{$w}_help") }}</p>
                    <a href="{{ $uri }}" class="fw-btn fw-btn-ghost mt-3 min-h-11 sm:hidden">{{ __('forumwright::two_factor.open_app') }}</a>
                    <p class="mt-4 text-sm text-fw-muted">{{ __('forumwright::two_factor.no_scan') }}</p>
                    <p class="mt-1 flex flex-wrap items-center gap-2" x-data="{ done: false }"><code class="fw-tf-key" dir="ltr">{{ trim(chunk_split($secret, 4, ' ')) }}</code><button type="button" x-cloak x-show="navigator.clipboard" class="fw-btn fw-btn-ghost min-h-11" x-on:click="navigator.clipboard.writeText(@js($secret)).then(() => done = true)" x-text="done ? @js(__('forumwright::two_factor.copied')) : @js(__('forumwright::two_factor.copy'))">{{ __('forumwright::two_factor.copy') }}</button></p>
                </div>
            </div>
            <form method="POST" action="{{ route('forumwright.settings.two-factor.confirm') }}" class="mt-6 border-t border-fw-line pt-5" x-data="{ sent: false }" x-on:submit="sent = true" x-on:pageshow.window="sent = false">
                @csrf
                <input type="hidden" name="setup" value="{{ $setup }}">
                <label for="tf-code" class="mb-1.5 block font-bold text-fw-text">{{ __("forumwright::two_factor.{$w}_code") }}</label>
                <input id="tf-code" type="text" name="code" required maxlength="20" inputmode="numeric" autocomplete="one-time-code" dir="ltr" class="fw-input fw-tf-digits w-full sm:max-w-md" @error('code') aria-invalid="true" aria-describedby="tf-code-e" @enderror>
                @error('code')<p id="tf-code-e" class="mt-1.5 text-sm font-semibold text-fw-danger" role="alert">{{ $message }}</p>@enderror
                @unless ($first)<p class="mt-3 text-sm text-fw-muted">{{ __('forumwright::two_factor.signs_out') }}</p>@endunless
                <div class="mt-5 flex flex-wrap gap-3">
                    <button type="submit" x-bind:disabled="sent" class="fw-btn fw-btn-primary min-h-11 flex-auto sm:flex-none">{{ __("forumwright::two_factor.{$w}_button") }}</button>
                    <button type="submit" form="tf-cancel" class="fw-btn fw-btn-ghost min-h-11 flex-auto sm:flex-none">{{ __('forumwright::two_factor.cancel') }}</button>
                </div>
            </form>
            <form id="tf-cancel" method="POST" action="{{ route('forumwright.settings.two-factor.cancel') }}">@csrf</form>
        </section>
    </div>
@endsection
