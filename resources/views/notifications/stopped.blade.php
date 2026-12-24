@extends('forumwright::layouts.app', ['title' => __('forumwright::notifications.title')])

@section('content')
    <section class="fw-card mx-auto max-w-lg p-8 text-center">
        <p class="text-lg font-bold text-fw-text">{{ __('forumwright::notifications.digest_stopped') }}</p>
    </section>
@endsection
