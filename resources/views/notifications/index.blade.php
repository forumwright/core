@extends('forumwright::layouts.app', ['title' => __('forumwright::notifications.title')])

@push('head')
    @vite('resources/css/notifications.css')
@endpush

@section('content')
    @include('forumwright::notifications.list', ['page' => true])
    @if ($rows->hasPages())<div class="mx-auto mt-4 max-w-2xl">{{ $rows->links() }}</div>@endif
@endsection
