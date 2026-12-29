{{-- The signs on the pages about resumes. $name, and $size in pixels. --}}
@php
    $paths = [
        'up' => 'M12 16V4M7 9l5-5 5 5M4 20h16', 'down' => 'M12 4v12M7 11l5 5 5-5M4 20h16', 'lock' => 'M6 11h12v9H6zM8 11V8a4 4 0 0 1 8 0v3', 'tick' => 'm5 12.5 4.5 4.5L19 7.5',
        'info' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM12 8v5M12 16v.01', 'pen' => 'M4 20h4L19 9l-4-4L4 16zM13 7l4 4', 'file' => 'M7 3h7l5 5v13H7zM14 3v5h5M10 13h6M10 17h6',
        'paste' => 'M8 5H5v16h14V5h-3M8 3h8v4H8zM8 12h8M8 16h5', 'work' => 'M4 8h16v11H4zM9 8V5h6v3', 'education' => 'm3 9 9-5 9 5-9 5zM7 11v5c3 2 7 2 10 0v-5',
        'language' => 'M4 5h9M8.500 3v2M11 5c-.8 4-3.500 7-7 8.500M6 9c1 2 3 3.800 5.500 4.500M13 20l4-10 4 10M14.500 16.500h5', 'certificate' => 'M12 14a5 5 0 1 0 0-10 5 5 0 0 0 0 10zm-3-1-2 8 5-3 5 3-2-8',
    ];
@endphp
<svg width="{{ $size ?? 20 }}" height="{{ $size ?? 20 }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="shrink-0"><path d="{{ $paths[$name] }}"/></svg>
