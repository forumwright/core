@extends('forumwright::layouts.app', ['title' => __('forumwright::members.'.$which.'_of', ['name' => $user->display_name])])

@section('content')
    <p class="mb-3 text-sm"><a href="{{ route('forumwright.profile', $user->handle) }}">&larr; {{ $user->display_name }}</a></p>
    <h1 class="mb-3 text-xl font-bold text-fw-text">{{ __('forumwright::members.'.$which.'_of', ['name' => $user->display_name]) }}</h1>

    @if ($people->isEmpty())
        <p class="fw-muted">{{ __('forumwright::members.'.$which.'_none') }}</p>
    @else
        <ul class="fw-card divide-y divide-fw-line px-4">
            @foreach ($people as $person)
                @include('forumwright::partials.person', ['person' => $person])
            @endforeach
        </ul>
        <nav class="mt-4 flex justify-between gap-2" aria-label="{{ __('forumwright::ui.pages') }}">
            @if ($people->previousPageUrl())
                <a href="{{ $people->previousPageUrl() }}" class="fw-btn fw-btn-ghost" rel="prev">{{ __('forumwright::ui.newer') }}</a>
            @else <span></span> @endif
            @if ($people->nextPageUrl())
                <a href="{{ $people->nextPageUrl() }}" class="fw-btn fw-btn-ghost" rel="next">{{ __('forumwright::ui.older') }}</a>
            @endif
        </nav>
    @endif
@endsection
