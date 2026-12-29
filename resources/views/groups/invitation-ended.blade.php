@extends('forumwright::layouts.app', ['title' => __('forumwright::groups.invite_ended'), 'noindex' => true])

{{-- The same words whatever the reason, also for somebody who's kept out. --}}
@section('content')
    @vite('resources/css/invites.css')
    <div class="fw-gi-sad">
        <div class="fw-gi-sad-top"><span aria-hidden="true"><x-fw::icon name="clock" :size="34" /></span></div>
        <div class="fw-gi-sad-in"><h1>{{ __('forumwright::groups.invite_ended') }}</h1><p>{{ __('forumwright::groups.invite_ended_help') }}</p>
            <a href="{{ route('forumwright.groups') }}" class="fw-btn fw-btn-primary">{{ __('forumwright::groups.invite_ended_go') }}</a></div>
    </div>
@endsection
