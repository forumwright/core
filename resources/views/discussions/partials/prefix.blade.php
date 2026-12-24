{{-- A prefix pill: the label on its own colour, text kept readable (dark text on light colours, white on dark). --}}
@php
    $hex = ltrim((string) $prefix->color, '#');
    [$r, $g, $b] = strlen($hex) === 6 ? [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))] : [71, 85, 105];
    $ink = (0.299 * $r + 0.587 * $g + 0.114 * $b) > 150 ? '#14213d' : '#ffffff';
@endphp
<span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-extrabold tracking-wide" style="background: {{ $prefix->color }}; color: {{ $ink }}">{{ $prefix->label }}</span>
