{{-- The owner's own menu in the header's row. What has no room is under "More": worked out before the page is sent (Menu\Room),
     for a computer (from 1280 px) and for a small one (from 1024 px). Groups open by pressing, also without JavaScript. --}}
@php
    [$never, $small] = [$over[1280], $over[1024]];
    $only = fn (int $n): string => in_array($n, $small, true) ? 'max-xl:hidden' : '';
@endphp
<nav data-fw-menu aria-label="{{ __('forumwright::ui.main_menu') }}" class="fw-nav {{ $logo ? 'is-beside-logo' : '' }} {{ $few ? 'hidden sm:flex' : 'hidden lg:flex' }}">
@foreach ($items as $n => $item)
@continue(isset($item['button']) || in_array($n, $never, true))
@if (isset($item['kids']))
    @include('forumwright::partials.menu.group', ['group' => $item, 'class' => $only($n)])
@else
    <a href="{{ $item['url'] }}" @if ($item['active']) aria-current="page" @endif @if ($item['tab'] ?? false) target="_blank" rel="noopener" @endif class="fw-nav-word {{ $only($n) }}">{{ $item['label'] }}@include('forumwright::partials.menu.tab', ['item' => $item])</a>
@endif
@endforeach
@if ($small !== [])
    @php $lit = fn (array $some): bool => array_filter($some, fn (int $n): bool => $items[$n]['active'] || ($items[$n]['on'] ?? false)) !== []; @endphp
    <details class="fw-nav-group {{ $never === [] ? 'xl:hidden' : '' }}" name="fw-nav">
        <summary class="fw-nav-word {{ $lit($never) ? 'is-on' : ($lit($small) ? 'is-on-small' : '') }}">{{ __('forumwright::ui.nav_more') }}<x-fw::icon name="chevron-down" :size="13" /></summary>
        <div class="fw-card fw-nav-pop">
            @foreach ($small as $n)
                <div class="{{ in_array($n, $never, true) ? '' : 'xl:hidden' }}">
                @if (isset($items[$n]['kids']))
                    <p class="fw-nav-head">{{ $items[$n]['label'] }}</p>
                    @include('forumwright::partials.menu.list', ['kids' => $items[$n]['kids']])
                @else
                    @include('forumwright::partials.menu.list', ['kids' => [$items[$n]]])
                @endif
                </div>
            @endforeach
        </div>
    </details>
@endif
@foreach ($items as $item)
@if (isset($item['button']))
    <a href="{{ $item['url'] }}" @if ($item['active']) aria-current="page" @endif @if ($item['tab'] ?? false) target="_blank" rel="noopener" @endif class="fw-nav-word fw-nav-button">{{ $item['label'] }}@include('forumwright::partials.menu.tab', ['item' => $item])</a>
@endif
@endforeach
</nav>
