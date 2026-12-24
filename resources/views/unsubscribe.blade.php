@extends('forumwright::layouts.app', ['title' => __('forumwright::messages.unsub_title')])

@section('content')
    <div class="mx-auto max-w-md">
        <div class="fw-card p-6 sm:p-8">
            @if ($done)
                <h1 class="text-2xl font-bold text-fw-text">{{ __('forumwright::messages.unsub_done_title') }}</h1>
                <p class="mt-3 text-fw-text">{{ __('forumwright::messages.unsub_done_body') }}</p>
            @else
                <h1 class="text-2xl font-bold text-fw-text">{{ __('forumwright::messages.unsub_title') }}</h1>
                <p class="mt-3 text-fw-text">{{ __('forumwright::messages.unsub_body', ['handle' => "\u{2066}@".$user->handle."\u{2069}"]) }}</p>
                <form method="POST" action="{{ $action }}" class="mt-5">
                    <button type="submit" class="fw-btn fw-btn-primary w-full">{{ __('forumwright::messages.unsub_button') }}</button>
                </form>
            @endif
        </div>
    </div>
@endsection
