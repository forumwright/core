{{-- A ring of real numbers on a dark band: $segments = [[label, count, colour]…], $total, $caption, $label (for screen readers). --}}
@php
    $sum = array_sum(array_map(fn ($s) => $s[1], $segments));
    $stops = [];
    $at = 0;
    foreach ($segments as [$l, $n, $c]) {
        if ($n <= 0) continue;
        $from = round($at / max(1, $sum) * 100, 2);
        $at += $n;
        $stops[] = $c.' '.$from.'% '.round($at / max(1, $sum) * 100, 2).'%';
    }
    $fill = $stops === [] ? 'rgba(255,255,255,.14) 0 100%' : implode(', ', $stops);
@endphp
<div class="flex items-center gap-5">
    <div role="img" aria-label="{{ $label }}" class="fw-ring grid size-[136px] shrink-0 place-items-center rounded-full" style="background: conic-gradient({{ $fill }}); box-shadow: 0 0 44px rgba(167,139,250,.28)">
        <div class="grid size-[104px] place-items-center rounded-full bg-[#0f1a2e] text-center">
            <div><div class="text-[28px] font-extrabold leading-none text-white">{{ number_format($total) }}</div><div class="mt-1 text-[11px] text-[#a9b6d0]">{{ $caption }}</div></div>
        </div>
    </div>
    <ul class="grid gap-2 text-[13px] text-[#d6dcea]" aria-hidden="true">
        @foreach ($segments as [$l, $n, $c])
            <li class="flex items-center gap-2"><span class="size-2.5 shrink-0 rounded-[3px]" style="background: {{ $c }}"></span><span class="truncate">{{ $l }} · {{ number_format($n) }}</span></li>
        @endforeach
    </ul>
</div>
