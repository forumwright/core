<div class="mx-auto max-w-3xl">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-extrabold text-fw-text">{{ __('forumwright::connections.title') }}</h1>
        <a href="{{ route('forumwright.profile.connections', $me->handle) }}" class="fw-btn fw-btn-ghost">{{ __('forumwright::connections.connections') }} · {{ number_format($total) }}</a>
    </div>

    <section aria-labelledby="c-in" class="mb-6">
        <h2 id="c-in" class="mb-2 px-1 text-xs font-bold uppercase tracking-[.08em] text-fw-muted">{{ __('forumwright::connections.requests') }} · {{ $incoming->count() }}</h2>
        @if ($incoming->isEmpty())
            <p class="fw-card p-5 text-fw-muted">{{ __('forumwright::connections.none_requests') }}</p>
        @else
            <ul class="fw-card divide-y divide-fw-line p-0">
                @foreach ($incoming as $c)
                    @php $p = $people[$c->otherThan($me->id)]; $l = $labels->get($c->label_id); @endphp
                    <li class="flex flex-wrap items-center gap-3 px-4 py-3.5" wire:key="in-{{ $c->id }}" x-data="{ open: false }" x-on:click.outside="open = false">
                        @include('forumwright::partials.avatar', ['user' => $p, 'size' => 48])
                        <div class="min-w-0 flex-[1_1_12rem]">
                            <a href="{{ route('forumwright.profile', $p->handle) }}" class="font-bold text-fw-text no-underline transition-colors hover:text-fw-accent">{{ $p->display_name }}</a>
                            <p class="text-sm text-fw-muted">{{ __('forumwright::connections.wants_short', ['label' => $l?->name]) }} · {{ $c->created_at?->diffForHumans() }}</p>
                        </div>
                        <div class="relative flex flex-wrap items-center gap-2">
                            <button type="button" wire:click="accept({{ $c->id }}, null)" class="fw-btn fw-btn-primary">{{ __('forumwright::connections.accept') }}</button>
                            @if ($askable->count() > 1)
                                <button type="button" x-on:click="open = ! open" x-bind:aria-expanded="open" aria-haspopup="menu" class="fw-btn fw-btn-ghost">{{ __('forumwright::connections.accept_as') }} <span aria-hidden="true">▾</span></button>
                                <div x-show="open" x-cloak role="menu" class="fw-card fixed inset-x-3 bottom-3 z-50 max-h-[70vh] overflow-y-auto sm:absolute sm:inset-x-auto sm:bottom-auto sm:end-0 sm:top-full sm:mt-2 sm:max-h-none sm:overflow-visible sm:w-60 p-2 shadow-xl">
                                    @foreach ($askable as $a)
                                        <button type="button" role="menuitem" wire:click="accept({{ $c->id }}, {{ $a->id }})" x-on:click="open = false" class="flex w-full items-center gap-3 rounded-xl px-2.5 py-2 text-start hover:bg-fw-bg">
                                            <span class="grid size-8 shrink-0 place-items-center rounded-xl text-white" style="background: {{ $a->color }}" aria-hidden="true">@include('forumwright::partials.connection-icon', ['icon' => $a->icon, 'size' => 15])</span>
                                            <span class="font-bold text-fw-text">{{ $a->name }}</span>
                                        </button>
                                    @endforeach
                                </div>
                            @endif
                            <button type="button" wire:click="withdraw({{ $c->id }})" class="fw-btn fw-btn-ghost" aria-label="{{ __('forumwright::connections.decline_label', ['name' => $p->display_name]) }}">{{ __('forumwright::connections.decline') }}</button>
                        </div>
                    </li>
                @endforeach
            </ul>
            <p class="mt-2 px-1 text-sm text-fw-muted">{{ __('forumwright::connections.decline_help') }}</p>
        @endif
    </section>

    @if ($outgoing->isNotEmpty())
        <section aria-labelledby="c-out">
            <h2 id="c-out" class="mb-2 px-1 text-xs font-bold uppercase tracking-[.08em] text-fw-muted">{{ __('forumwright::connections.asked') }} · {{ $outgoing->count() }}</h2>
            <ul class="fw-card divide-y divide-fw-line p-0">
                @foreach ($outgoing as $c)
                    @php $p = $people[$c->otherThan($me->id)]; $l = $labels->get($c->label_id); @endphp
                    <li class="flex flex-wrap items-center gap-3 px-4 py-3" wire:key="out-{{ $c->id }}">
                        @include('forumwright::partials.avatar', ['user' => $p, 'size' => 40])
                        <div class="min-w-0 flex-[1_1_12rem]">
                            <a href="{{ route('forumwright.profile', $p->handle) }}" class="font-bold text-fw-text no-underline transition-colors hover:text-fw-accent">{{ $p->display_name }}</a>
                            <p class="text-sm text-fw-muted">{{ __('forumwright::connections.requested', ['label' => $l?->name]) }}</p>
                        </div>
                        <button type="button" wire:click="withdraw({{ $c->id }})" class="fw-btn fw-btn-quiet">{{ __('forumwright::connections.cancel') }}</button>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
