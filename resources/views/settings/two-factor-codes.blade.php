@extends('forumwright::layouts.app', ['title' => $title, 'noindex' => true])

@push('head')@vite('resources/css/two-factor.css')@endpush

@section('content')
    <div class="mx-auto max-w-3xl">
        @include('forumwright::settings.nav')
        <section class="fw-card p-5 sm:p-8" aria-labelledby="tf-codes">
            <h1 id="tf-codes" class="text-2xl font-extrabold text-fw-text">{{ __($first ? 'forumwright::two_factor.saved_first' : 'forumwright::two_factor.saved_title') }}</h1>
            <p class="mt-1 text-fw-muted">{{ __('forumwright::two_factor.saved_help') }}</p>
            <ol class="fw-tf-codes mt-5" dir="ltr">@foreach ($codes as $code)<li><code>{{ $code }}</code></li>@endforeach</ol>
            <div class="mt-4 flex flex-wrap items-center gap-3" x-data="{ done: false }">
                <button type="button" x-cloak x-show="navigator.clipboard" class="fw-btn fw-btn-ghost min-h-11 flex-auto sm:flex-none" x-on:click="navigator.clipboard.writeText(@js(implode("\n", $codes))).then(() => done = true)" x-text="done ? @js(__('forumwright::two_factor.copied')) : @js(__('forumwright::two_factor.copy'))">{{ __('forumwright::two_factor.copy') }}</button>
                <a class="fw-btn fw-btn-ghost min-h-11 flex-auto sm:flex-none" download="{{ $file }}" href="data:text/plain;charset=utf-8,{{ rawurlencode(implode("\r\n", $codes)) }}">{{ __('forumwright::two_factor.download') }}</a>
            </div>
            <p class="mt-4 text-sm text-fw-muted">{{ __('forumwright::two_factor.saved_where') }}</p>
            <p class="fw-mail-note mt-4 rounded-2xl p-4 font-semibold" role="note">{{ __('forumwright::two_factor.saved_wait') }}</p>
            <form method="POST" action="{{ route('forumwright.settings.two-factor.saved') }}" class="mt-5 border-t border-fw-line pt-5">@csrf<button type="submit" class="fw-btn fw-btn-primary min-h-11 w-full sm:w-auto">{{ __('forumwright::two_factor.saved_button') }}</button></form>
        </section>
    </div>
@endsection
