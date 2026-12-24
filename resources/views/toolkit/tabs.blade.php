@props(['items', 'label', 'current' => null])
@php
    use Forumwright\View\Kit;
    $list = [];
    foreach ($items as $key => $item) {
        $list[$key] = is_array($item) ? $item + ['label' => ''] : ['label' => $item];
    }
    $links = collect($list)->contains(fn ($i) => isset($i['href']));
    $current ??= array_key_first(array_filter($list, fn ($i) => $i['current'] ?? false)) ?? ($links ? null : array_key_first($list));
    $id = 'fwk-tabs-'.substr(md5($label.implode('|', array_keys($list))), 0, 8);
    $own = ['label', 'href', 'count', 'current'];
@endphp
@if ($links)
<nav {{ $attributes->class('fwk-tabs')->merge(['aria-label' => $label]) }} data-fw-scroll-hint>
    @foreach ($list as $key => $item)<a href="{{ Kit::href($item['href'] ?? '') ?? '#' }}" @if ((string) $key === (string) $current && $current !== null) aria-current="page" @endif {{ Kit::extra($item, $own) }}>{{ $item['label'] }}@isset($item['count'])<span class="fwk-badge fwk-neutral">{{ $item['count'] }}</span>@endisset</a>@endforeach
</nav>
@else
<div {{ $attributes }} data-fwk="tabs">
    <div class="fwk-tabs" role="tablist" aria-label="{{ $label }}" data-fw-scroll-hint>
        @foreach ($list as $key => $item)<button type="button" role="tab" id="{{ $id }}-{{ $loop->index }}" aria-controls="{{ $id }}-{{ $loop->index }}-panel" aria-selected="{{ (string) $key === (string) $current ? 'true' : 'false' }}" @if ((string) $key !== (string) $current) tabindex="-1" @endif wire:ignore.self {{ Kit::extra($item, $own) }}>{{ $item['label'] }}@isset($item['count'])<span class="fwk-badge fwk-neutral">{{ $item['count'] }}</span>@endisset</button>@endforeach
    </div>
    @foreach ($list as $key => $item)<div role="tabpanel" class="fwk-panel" id="{{ $id }}-{{ $loop->index }}-panel" aria-labelledby="{{ $id }}-{{ $loop->index }}" tabindex="0" @if ((string) $key !== (string) $current) hidden @endif wire:ignore.self>{{ $__laravel_slots[$key] ?? '' }}</div>@endforeach
</div>
@endif
