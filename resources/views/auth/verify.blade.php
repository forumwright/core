@php $title = __('forumwright::auth.'.(['late' => 'link_late', 'other' => 'verify_other_title'][$link] ?? 'verify_title')); @endphp
@extends('forumwright::layouts.app', ['title' => $title, 'door' => true])

@section('content')
    <span class="fw-way-big"><x-fw::icon :name="$link === null ? 'mail' : 'clock'" :size="34" /></span>
    <h1>{{ $title }}</h1>
    @if ($waits)
        @unless (session('status'))<p class="fw-status mt-4" role="status">{{ __('forumwright::auth.verification_waits') }}</p>@endunless
        <p class="fw-way-sub">{{ __('forumwright::auth.verify_waits', ['email' => auth()->user()->email]) }}</p>
    @elseif ($link !== null)
        <p class="fw-way-sub">{{ __('forumwright::auth.verify_'.$link.'_help', ['email' => auth()->user()->email]) }}</p>
    @else
        <p class="fw-way-sub">{{ __('forumwright::auth.verify_help', ['email' => auth()->user()->email]) }}</p>
    @endif
    <ol class="fw-way-steps">
        <li class="is-done"><x-fw::icon name="check" :size="16" />{{ __('forumwright::auth.step_made') }}</li>
        <li aria-current="step">{{ __('forumwright::auth.step_confirm') }}</li>
        <li>{{ __('forumwright::auth.step_hello') }}</li>
    </ol>
    <form method="POST" action="{{ route('verification.send') }}">
        @csrf
        <button type="submit" class="fw-btn {{ $link === null ? 'fw-btn-ghost' : 'fw-btn-primary' }} w-full">{{ __('forumwright::auth.'.($link === null ? 'resend' : 'link_new')) }}</button>
    </form>
    <p class="fw-way-alt">{{ __('forumwright::auth.look_in_spam') }}<br><a href="{{ route('forumwright.settings.email') }}" class="fw-way-link">{{ __('forumwright::auth.wrong_address') }}</a></p>
@endsection
