{{-- A progress ring: $pct (0–100), $size px; on dark ($dark) or light ground. --}}
@php
    $size ??= 120; $pct = max(0, min(100, (int) ($pct ?? 0))); $dark ??= false; $label ??= $pct.'%'; $sub ??= null;
    $r = 52; $c = 2 * M_PI * $r; $on = round($c * $pct / 100, 1);
@endphp
<svg width="{{ $size }}" height="{{ $size }}" viewBox="0 0 120 120" role="img" aria-label="{{ __('forumwright::courses.percent_done', ['pct' => $pct]) }}" class="fw-ring-svg shrink-0">
    <circle cx="60" cy="60" r="{{ $r }}" fill="none" stroke="{{ $dark ? 'rgba(255,255,255,.14)' : 'var(--fw-line)' }}" stroke-width="11"/>
    @if ($pct > 0)<g transform="rotate(-90 60 60)"><circle cx="60" cy="60" r="{{ $r }}" fill="none" stroke="{{ $pct >= 100 ? '#22c55e' : ($dark ? '#5be3a0' : 'var(--fw-accent)') }}" stroke-width="11" stroke-linecap="round" stroke-dasharray="{{ $on }} {{ round($c, 1) }}" class="fw-ring"/></g>@endif {{-- turned by its frame: Safari forgets a turn of its own once an animation has moved it --}}
    <text x="60" y="{{ $sub ? 61 : 68 }}" text-anchor="middle" fill="{{ $dark ? '#fff' : 'var(--fw-text)' }}" font-weight="800" font-size="{{ $size < 70 ? 34 : 28 }}">{{ $label }}</text>
    @if ($sub)<text x="60" y="81" text-anchor="middle" fill="{{ $dark ? 'rgba(255,255,255,.75)' : 'var(--fw-muted)' }}" font-size="10">{{ $sub }}</text>@endif
</svg>
