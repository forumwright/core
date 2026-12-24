@extends('forumwright::layouts.app', ['title' => __('forumwright::members.muted_title'), 'noindex' => true])

@section('content')
    <div class="mx-auto max-w-3xl">
        @include('forumwright::settings.nav')
        <p class="mb-5 text-fw-muted">{{ __('forumwright::members.muted_intro') }}</p>

        <section class="fw-card p-5 sm:p-6" aria-labelledby="mute-words">
            <h2 id="mute-words" class="text-lg font-extrabold text-fw-text">{{ __('forumwright::members.muted_words') }}</h2>
            <p class="mt-1 text-sm text-fw-muted">{{ __('forumwright::members.muted_words_help') }}</p>
            <form method="POST" action="{{ route('forumwright.mutes.store') }}" class="mt-4 flex flex-wrap gap-2">
                @csrf
                <input type="hidden" name="kind" value="word">
                <label for="mute-word" class="sr-only">{{ __('forumwright::members.muted_add_word') }}</label>
                <input id="mute-word" name="value" maxlength="40" required placeholder="{{ __('forumwright::members.muted_word_placeholder') }}" class="fw-input min-w-0 flex-1">
                <button type="submit" class="fw-btn fw-btn-primary">{{ __('forumwright::members.muted_add') }}</button>
            </form>
            @error('value')<p class="mt-1.5 text-sm font-semibold text-fw-danger">{{ $message }}</p>@enderror
            @if ($words !== [])
                <ul class="mt-4 flex flex-wrap gap-2">
                    @foreach ($words as $w)
                        <li class="inline-flex items-center gap-1 rounded-full bg-fw-bg py-1 ps-3 pe-1 font-semibold text-fw-text">{{ $w }}
                            @include('forumwright::partials.mute-button', ['kind' => 'word', 'value' => $w, 'label' => '', 'icon' => true, 'class' => 'grid size-7 place-items-center rounded-full text-fw-muted hover:bg-fw-surface hover:text-fw-danger'])
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        @foreach ($lists as $key => [$kind, $items])
            <section class="fw-card mt-5 p-5 sm:p-6" aria-labelledby="mute-{{ $key }}">
                <h2 id="mute-{{ $key }}" class="text-lg font-extrabold text-fw-text">{{ __('forumwright::members.muted_'.$key) }}</h2>
                @if ($kind === 'tag' && $allTags->isNotEmpty())
                    <form method="POST" action="{{ route('forumwright.mutes.store') }}" class="mt-3 flex flex-wrap gap-2">
                        @csrf
                        <input type="hidden" name="kind" value="tag">
                        <label for="mute-tag" class="sr-only">{{ __('forumwright::members.muted_add_tag') }}</label>
                        <select id="mute-tag" name="value" class="fw-input min-w-0 flex-1">@foreach ($allTags as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select>
                        <button type="submit" class="fw-btn fw-btn-ghost">{{ __('forumwright::members.muted_add') }}</button>
                    </form>
                @endif
                @if ($items->isEmpty())
                    <p class="mt-2 text-sm text-fw-muted">{{ __('forumwright::members.muted_none_'.$key) }}</p>
                @else
                    <ul class="mt-3 divide-y divide-fw-line">
                        @foreach ($items as [$id, $item])
                            <li class="flex min-w-0 items-center gap-3 py-2.5">
                                @if ($kind === 'person' && $item)@include('forumwright::partials.avatar', ['user' => $item, 'size' => 32])@endif
                                @if ($item)
                                    <span class="min-w-0 flex-1 truncate font-semibold text-fw-text">{{ \Forumwright\Members\MuteTargets::name($item) }}</span>
                                @else
                                    <span class="min-w-0 flex-1 text-fw-muted">{{ __('forumwright::members.muted_closed_'.$kind) }}</span>
                                @endif
                                @include('forumwright::partials.mute-button', ['kind' => $kind, 'value' => $id, 'label' => '', 'class' => 'fw-btn fw-btn-ghost !min-h-9'])
                            </li>
                        @endforeach
                    </ul>
                    @if ($items->hasPages())<div class="mt-4">{{ $items->links() }}</div>@endif
                @endif
            </section>
        @endforeach
    </div>
@endsection
