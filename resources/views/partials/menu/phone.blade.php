{{-- The owner's own menu in the Menu on phones: the same order, and groups unfold in place, one at a time. The one you're in is open. --}}
@foreach ($items as $item)
@continue($item['url'] === route('forumwright.search')) {{-- it stands on top already --}}
@if (isset($item['kids']))
    <details class="fw-phone-group" name="fw-phone" @if ($item['on'] ?? false) open @endif>
        <summary class="fwk-link {{ ($item['on'] ?? false) ? 'is-on' : '' }}">{{ \Forumwright\View\Icons::orPlain($item['icon']) }}<span>{{ $item['label'] }}</span><x-fw::icon name="chevron-down" :size="17" /></summary>
        <div>
        @foreach ($item['kids'] as $kid)
            @if (isset($kid['line']))<hr>
            @elseif ($kid['url'] === null)<p class="fw-nav-head">{{ $kid['label'] }}</p>
            @else @include('forumwright::partials.menu.phone-link', ['item' => $kid])
            @endif
        @endforeach
        </div>
    </details>
@else
    @include('forumwright::partials.menu.phone-link', ['item' => $item])
@endif
@endforeach
