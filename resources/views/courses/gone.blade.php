{{-- An old link to a course that was deleted. --}}
@extends('forumwright::layouts.app', ['title' => __('forumwright::courses.gone'), 'noindex' => true])

@section('content')
    <section class="fw-card mx-auto mt-6 max-w-lg p-8 text-center">
        <h1 class="text-2xl font-extrabold text-fw-text">{{ __('forumwright::courses.gone') }}</h1>
        <p class="mt-2 text-fw-muted">{{ __('forumwright::courses.gone_help') }}</p>
        <a href="{{ route('forumwright.courses') }}" class="fw-btn fw-btn-primary mt-5 no-underline">{{ __('forumwright::courses.gone_more') }}</a>
    </section>
    {{-- Livewire adds its scripts by itself only to pages that answer 200. --}}
    @livewireScripts
@endsection
