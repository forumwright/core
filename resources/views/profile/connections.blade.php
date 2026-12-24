@extends('forumwright::layouts.app', ['title' => ($picked?->plural ?? __('forumwright::connections.connections')).' · '.$user->display_name])

@section('content')
    <p class="mb-3 text-sm"><a href="{{ route('forumwright.profile', $user->handle) }}">&larr; {{ $user->display_name }}</a></p>
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-extrabold text-fw-text">{{ $picked?->plural ?? __('forumwright::connections.connections') }} <span class="text-fw-muted">· {{ $user->display_name }}</span></h1>
        @if ($isSelf)<a href="{{ route('forumwright.connections') }}" class="fw-btn fw-btn-ghost">{{ __('forumwright::connections.requests') }}</a>@endif
    </div>
    @if ($tabs->count() > 1)
        <nav data-fw-scroll-hint aria-label="{{ __('forumwright::connections.connections') }}" class="mb-4 flex gap-2 overflow-x-auto pb-1">
            <a href="{{ route('forumwright.profile.connections', $user->handle) }}" @if ($picked === null) aria-current="page" @endif class="whitespace-nowrap rounded-full px-4 py-2 text-sm font-bold no-underline {{ $picked === null ? 'bg-fw-text text-fw-surface' : 'bg-fw-surface text-fw-text ring-1 ring-fw-line' }}">{{ __('forumwright::connections.all') }} {{ number_format($total) }}</a>
            @foreach ($tabs as $tab)
                <a href="{{ route('forumwright.profile.connections', [$user->handle, $tab['label']->key]) }}" @if ($picked?->id === $tab['label']->id) aria-current="page" @endif class="whitespace-nowrap rounded-full px-4 py-2 text-sm font-bold no-underline {{ $picked?->id === $tab['label']->id ? 'bg-fw-text text-fw-surface' : 'bg-fw-surface text-fw-text ring-1 ring-fw-line' }}">{{ $tab['label']->plural }} {{ number_format($tab['n']) }}</a>
            @endforeach
        </nav>
    @endif

    @if ($people->isEmpty())
        <section class="fw-card p-8 text-center">
            <p class="text-lg font-extrabold text-fw-text">{{ $isSelf ? __('forumwright::connections.none') : __('forumwright::connections.none_other', ['name' => $user->display_name, 'label' => mb_strtolower($picked?->plural ?? __('forumwright::connections.connections'))]) }}</p>
            @if ($isSelf)<p class="mx-auto mt-2 max-w-md text-fw-muted">{{ __('forumwright::connections.none_help') }}</p>@endif
        </section>
    @else
        <ul class="grid gap-3" style="grid-template-columns: repeat(auto-fill, minmax(min(260px, 100%), 1fr))">
            @foreach ($people as $p)
                @php $l = $labels->get((int) $p->connection_label); @endphp
                <li class="fw-card flex min-w-0 items-center gap-3 p-3.5">
                    <span class="relative shrink-0">
                        @include('forumwright::partials.avatar', ['user' => $p, 'size' => 48])
                        @if ($p->online_now)<span class="absolute end-0 bottom-0 size-3.5 rounded-full bg-green-500" style="box-shadow: 0 0 0 2px var(--fw-surface)"><span class="sr-only">{{ __('forumwright::members.online') }}</span></span>@endif
                    </span>
                    <span class="min-w-0 flex-1">
                        {{ \Forumwright\View\Names::open($p) }}<a href="{{ route('forumwright.profile', $p->handle) }}" class="block truncate font-bold text-fw-text no-underline transition-colors hover:text-fw-accent">{{ $p->display_name }}</a>{{ \Forumwright\View\Names::beside($p) }}
                        @if ($l)
                            <span class="mt-1 inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-extrabold" style="background: color-mix(in oklab, {{ $l->color }} 14%, var(--fw-surface)); color: color-mix(in oklab, {{ $l->color }} 70%, var(--fw-text))">@include('forumwright::partials.connection-icon', ['icon' => $l->icon, 'size' => 11]){{ $l->nameFor($p->connection_subject === null ? null : (int) $p->connection_subject, (int) $p->id) }}</span>
                        @endif
                    </span>
                </li>
            @endforeach
        </ul>
        <nav class="mt-4 flex justify-between gap-2" aria-label="{{ __('forumwright::ui.pages') }}">
            @if ($people->previousPageUrl())<a href="{{ $people->previousPageUrl() }}" class="fw-btn fw-btn-ghost" rel="prev">{{ __('forumwright::ui.newer') }}</a>@else <span></span> @endif
            @if ($people->nextPageUrl())<a href="{{ $people->nextPageUrl() }}" class="fw-btn fw-btn-ghost" rel="next">{{ __('forumwright::ui.older') }}</a>@endif
        </nav>
    @endif
@endsection
