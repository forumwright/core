@props(['look' => 'primary', 'size' => 'normal', 'icon' => null, 'busy' => false, 'href' => null, 'label' => null])
@php
    use Forumwright\View\{Icons, Kit};
    $look = Kit::pick('button', 'look', $look, 'primary', 'ghost', 'quiet', 'danger');
    $small = Kit::pick('button', 'size', $size, 'normal', 'small') === 'small';
    $to = $href === null ? null : Kit::href($href);
    $words = trim((string) $slot);
    $attributes = $attributes->class(['fw-btn fwk-btn', 'fw-btn-'.$look => $look !== 'danger', 'fwk-danger' => $look === 'danger', 'fwk-small' => $small, 'fwk-icon' => $words === ''])
        ->merge(array_filter(['aria-label' => $label, 'aria-busy' => $busy ? 'true' : null]));
@endphp
@if ($href !== null)
<a @if ($to !== null) href="{{ $to }}" @else role="link" aria-disabled="true" @endif {{ $attributes }}>@if ($icon){{ Icons::svg($icon, $small ? 17 : ($words === '' ? 20 : 18)) }}@endif{{ $slot }}</a>
@else
<button {{ $attributes->merge(['type' => 'button', 'disabled' => (bool) $busy]) }}>@if ($icon){{ Icons::svg($icon, $small ? 17 : ($words === '' ? 20 : 18)) }}@endif{{ $slot }}</button>
@endif
