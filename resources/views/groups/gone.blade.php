{{-- An old link to a group that was deleted, or to a post in it. Only for one that everyone could read. --}}
@extends('forumwright::layouts.app', ['title' => __('forumwright::groups.gone'), 'noindex' => true])

@section('content')
    <section class="fw-card mx-auto mt-6 max-w-lg p-8 text-center">
        <h1 class="text-2xl font-extrabold text-fw-text">{{ __('forumwright::groups.gone') }}</h1>
        <p class="mt-2 text-fw-muted">{{ __('forumwright::groups.gone_help') }}</p>
        <a href="{{ route('forumwright.groups') }}" class="fw-btn fw-btn-primary mt-5 no-underline">{{ __('forumwright::groups.invite_ended_go') }}</a>
    </section>
    {{-- Livewire adds its scripts by itself only to pages that answer 200. --}}
    @livewireScripts
@endsection
