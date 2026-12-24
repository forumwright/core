@extends('forumwright::layouts.app', ['title' => __('forumwright::inbound.waiting_title'), 'noindex' => true])

@section('content')
    <div class="mx-auto max-w-3xl">
        <h1 class="text-2xl font-extrabold text-fw-text">{{ __('forumwright::inbound.waiting_title') }}</h1>
        <p class="mt-1 text-fw-muted">{{ __('forumwright::inbound.waiting_help', ['days' => $days]) }}</p>
        @error('reply')<p class="fw-mail-note mt-4 rounded-2xl p-4 font-semibold text-fw-danger" role="alert">{{ $message }}</p>@enderror

        @if ($full)<p class="fw-mail-note mt-4 rounded-2xl p-4 font-semibold text-fw-text" role="status">{{ __('forumwright::inbound.waiting_full') }}</p>@endif

        @forelse ($rows as $row)
            @php($post = $posts[$row->post_id] ?? null)
            <article class="fw-card mt-5 p-5 sm:p-6" aria-labelledby="w-{{ $row->id }}">
                <p class="text-sm text-fw-muted">{{ __($row->tag_id ? 'forumwright::inbound.waiting_new' : 'forumwright::inbound.waiting_to') }}</p>
                <h2 id="w-{{ $row->id }}" class="text-lg font-bold text-fw-text" style="overflow-wrap:anywhere">@if ($post)<a href="{{ $post->url() }}" class="text-fw-text transition-colors hover:text-fw-accent">{{ $post->title ?? __('forumwright::inbound.a_post') }}</a>@elseif ($row->post_id){{ __('forumwright::inbound.post_closed') }}@else{{ $row->title ?: __('forumwright::inbound.no_title') }}@endif</h2>
                <p class="mt-2 text-sm text-fw-muted" style="overflow-wrap:anywhere">{{ __('forumwright::inbound.waiting_from', ['sender' => $row->sender ?: __('forumwright::inbound.no_sender')]) }} · {{ \Illuminate\Support\Carbon::parse($row->created_at)->diffForHumans() }}</p>
                @if ($row->why)
                    <p class="mt-1 text-sm font-semibold text-fw-text">{{ __('forumwright::inbound.waiting_why_'.$row->why) }}</p>
                @elseif (! $row->checked)
                    <p class="mt-1 text-sm font-semibold text-fw-text">{{ __('forumwright::inbound.waiting_unchecked') }}</p>
                @endif
                <div class="fw-prose mt-4 rounded-2xl bg-fw-bg p-4 text-fw-text" style="overflow-wrap:anywhere">{!! \Forumwright\Content\RichText::clean($row->body) !!}</div>
                <form method="POST" action="{{ route('forumwright.replies.waiting.decide', $row->id) }}" class="mt-4 grid gap-4">
                    @csrf
                    @if ($row->checked && ! $row->why)
                        <label class="flex min-h-11 items-center gap-3 text-fw-text"><input type="checkbox" name="always" value="1" class="size-5 flex-none"> {{ __('forumwright::inbound.waiting_always') }}</label>
                    @endif
                    <div class="flex flex-wrap gap-3">
                        <button type="submit" name="yes" value="1" class="fw-btn fw-btn-primary min-h-11">{{ __('forumwright::inbound.waiting_yes') }}</button>
                        <button type="submit" name="yes" value="0" class="fw-btn fw-btn-ghost min-h-11">{{ __('forumwright::inbound.waiting_no') }}</button>
                    </div>
                </form>
            </article>
        @empty
            <p class="fw-card mt-5 p-6 text-fw-muted">{{ __('forumwright::inbound.waiting_none') }}</p>
        @endforelse

        @if ($accepted !== [])
            <section class="fw-card mt-8 p-5 sm:p-6" aria-labelledby="accepted">
                <h2 id="accepted" class="text-lg font-bold text-fw-text">{{ __('forumwright::inbound.accepted_title') }}</h2>
                <p class="mt-1 text-sm text-fw-muted">{{ __('forumwright::inbound.accepted_help') }}</p>
                <ul class="mt-3 grid gap-2">
                    @foreach ($accepted as $email)
                        <li class="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-fw-bg p-3 ps-4">
                            <bdi class="min-w-0 text-fw-text" style="overflow-wrap:anywhere">{{ $email }}</bdi>
                            <form method="POST" action="{{ route('forumwright.replies.accepted') }}">@csrf<button type="submit" name="email" value="{{ $email }}" class="fw-btn fw-btn-ghost min-h-11" aria-label="{{ __('forumwright::inbound.accepted_remove_this', ['email' => $email]) }}">{{ __('forumwright::inbound.accepted_remove') }}</button></form>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
@endsection
