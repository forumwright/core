@php $o = $this->online(); @endphp
<x-filament-widgets::widget>
    <div wire:poll.30s>
        <x-filament::section>
            <x-slot name="heading"><span class="fwd-live"><span class="fwd-live-dot" aria-hidden="true"></span>Online now</span></x-slot>
            <x-slot name="afterHeader"><span class="fwd-muted fwd-small">{{ number_format($o['today']) }} today</span></x-slot>
            <p class="fwd-big">{{ number_format($o['count']) }} <span class="fwd-muted">{{ $o['count'] === 1 ? 'member' : 'members' }} in the last {{ \Forumwright\Admin\Widgets\OnlineNow::MINUTES }} minutes</span></p>
            @if ($o['people']->isEmpty())
                <p class="fwd-muted fwd-small">Nobody right now. Members show here while they browse.</p>
            @else
                <ul class="fwd-people">
                    @foreach ($o['people'] as $u)
                        <li><a href="{{ route('forumwright.profile', $u->handle) }}" target="_blank" title="{{ $u->display_name }} · {{ $u->last_seen_at?->diffForHumans() }}">@include('forumwright::admin.widgets.partials.face', ['user' => $u, 'size' => 36])<span class="fwd-on" aria-hidden="true"></span><span class="sr-only">{{ $u->display_name }}</span></a></li>
                    @endforeach
                    @if ($o['count'] > $o['people']->count())<li class="fwd-more">+{{ number_format($o['count'] - $o['people']->count()) }}</li>@endif
                </ul>
            @endif
        </x-filament::section>
    </div>
</x-filament-widgets::widget>
