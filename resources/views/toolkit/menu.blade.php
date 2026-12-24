@props(['items', 'label' => null, 'icon' => 'more', 'look' => 'ghost', 'size' => 'normal'])
@php
    use Forumwright\View\{Icons, Kit};
    $own = ['label', 'href', 'icon', 'tone', 'role', 'type', 'tabindex', 'class'];
    $name = $label ?? __('forumwright::toolkit.more');
@endphp
<span data-fwk="menu" class="fwk-menu-at">
    @if (trim((string) $slot) === '')<x-fw::button :look="$look" :size="$size" :icon="$icon" :label="$name" {{ $attributes->merge(['aria-haspopup' => 'menu', 'aria-expanded' => 'false']) }} />
    @else<x-fw::button :look="$look" :size="$size" :icon="$icon === 'more' ? null : $icon" {{ $attributes->merge(['aria-haspopup' => 'menu', 'aria-expanded' => 'false']) }}>{{ $slot }}</x-fw::button>
    @endif
    <div class="fwk-menu" role="menu" aria-label="{{ $name }}" popover wire:ignore.self>
        @foreach ($items as $item)
            @php $inside = ($item['icon'] ?? null) ? Icons::svg($item['icon'], 18) : ''; $class = ($item['tone'] ?? '') === 'danger' ? 'fwk-bad' : ''; @endphp
            @if (isset($item['href']))<a role="menuitem" tabindex="-1" class="{{ $class }}" href="{{ Kit::href($item['href']) ?? '#' }}" {{ Kit::extra($item, $own) }}>{{ $inside }}{{ $item['label'] }}</a>
            @else<button type="button" role="menuitem" tabindex="-1" class="{{ $class }}" {{ Kit::extra($item, $own) }}>{{ $inside }}{{ $item['label'] }}</button>
            @endif
        @endforeach
    </div>
</span>
