{{-- The AI helper's own icons: $name, $size. --}}
@php
    $size ??= 20;
    $paths = [
        'mark' => '<path d="M5 4v15h14v-5H10V4z"/><path d="M5 9h2M5 13.5h2M14 16.5V19"/><circle cx="17.5" cy="6.5" r="2.2" fill="currentColor" stroke="none"/>',
        'book' => '<path d="M12 6.5C10 5 7 4.5 4 5v13c3-.5 6 0 8 1.5 2-1.5 5-2 8-1.5V5c-3-.5-6 0-8 1.5zM12 6.5v13"/>',
        'globe' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3 3.5 6 3.5 9S15 18 12 21c-3-3-3.5-6-3.5-9S9 6 12 3"/>',
        'people' => '<circle cx="9" cy="8" r="3.5"/><path d="M3 20c0-4 2.5-6 6-6s6 2 6 6M16 5a3.5 3.5 0 0 1 0 6.5M18 14.5c2 .8 3 2.7 3 5.5"/>',
        'lock' => '<rect x="5" y="11" width="14" height="9" rx="2.5"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
        'shield' => '<path d="M12 3 5 6v5c0 5 3 8 7 10 4-2 7-5 7-10V6z"/>',
        'key' => '<circle cx="8" cy="15" r="4"/><path d="m11 12 8-8M16 7l3 3"/>',
        'check' => '<path d="m5 12.5 4.5 4.5L19 7"/>',
        'info' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'hand' => '<circle cx="9" cy="8" r="3.5"/><path d="M3 20c0-4 2.5-6 6-6 1.5 0 2.8.4 3.8 1M18 13v6M15 16h6"/>',
        'chat' => '<path d="M4 5h16v11H10l-5 4v-4H4z"/>',
        'thumb' => '<path d="M7 11v9H4v-9zM7 11l4-7c1.5 0 2.5 1 2.2 2.7L12.6 10H19c1 0 1.7 1 1.4 2l-1.9 6.5c-.2.9-1 1.5-1.9 1.5H7"/>',
        'no' => '<path d="m6 6 12 12M18 6 6 18"/>',
        'pen' => '<path d="m4 20 1-4L16 5l3 3L8 19z"/>',
        'trash' => '<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/>',
        'search' => '<circle cx="11" cy="11" r="6.5"/><path d="m20 20-4-4"/>',
    ];
@endphp
<svg width="{{ $size }}" height="{{ $size }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="flex:none">{!! $paths[$name] !!}</svg>
