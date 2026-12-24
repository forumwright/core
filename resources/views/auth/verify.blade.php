@extends('forumwright::layouts.app', ['title' => __('forumwright::auth.verify_title')])

@section('content')
    <div class="mx-auto max-w-md">
        <div class="fw-card p-6 sm:p-8">
            <h1 class="text-2xl font-bold text-fw-text">{{ __('forumwright::auth.verify_title') }}</h1>
            <p class="mt-3 text-fw-text">{{ __('forumwright::auth.verify_help', ['email' => auth()->user()->email]) }}</p>
            <form method="POST" action="{{ route('verification.send') }}" class="mt-5">
                @csrf
                <button type="submit" class="fw-btn fw-btn-ghost">{{ __('forumwright::auth.resend') }}</button>
            </form>
            <p class="mt-4"><a href="{{ route('forumwright.settings.email') }}" class="inline-flex min-h-11 items-center font-semibold text-fw-accent">{{ __('forumwright::auth.wrong_address') }}</a></p>
        </div>
    </div>
@endsection
