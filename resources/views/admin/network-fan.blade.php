{{-- The site on one side and its networks on the other, a road to each. The squares, the names and the roads share one set of
     places: --y (a row's middle, in %) and --to (where the squares start), so a road always ends behind its square.
     $live: list of [key, name, way, trouble, out, back]. Where there's no room for the numbers, the list
     on the page shows them (.fwn-n). --}}
@php
    $n = count($live);
    $many = $n > 5; // two staggered columns of squares, a line of words each
    $wide = [1 => 30, 30, 26, 22, 18][$n] ?? 10;
    $gap = min($wide + 2, 96 / $n);
    $squares = [1 => 54, 54, 46, 40, 32][$n] ?? 29;
    $edge = [1 => 50, 29, 18, 12.5, 10][$n] ?? 8; // how far the first and the last row are from the ends
    $middle = fn (int $i): float => round($n === 1 ? 50 : $edge + $i * (100 - 2 * $edge) / ($n - 1), 2);
@endphp
<div class="fwn-fan {{ $many ? 'is-many' : '' }} {{ $n > 3 ? 'is-close' : '' }}" style="--sq:{{ $squares }}px;--wide:{{ $wide }}px">
    @foreach ($live as $i => $row)
        @php
            $y = $middle($i);
            $from = 50 + ($i - ($n - 1) / 2) * $gap / 1.88;
            $road = $many ? "M0 {$from}C35 {$from} 28 {$y} 62 {$y}H100" : "M0 {$from}C50 {$from} 50 {$y} 100 {$y}"; // straight before it passes between two squares
        @endphp
        <div aria-hidden="true" class="fwn-run {{ $row['trouble'] ? 'is-broken' : 'is-'.$row['way'] }} {{ $many && $i % 2 ? 'is-far' : '' }}">
            <svg class="fwn-bed" viewBox="0 0 100 100" preserveAspectRatio="none" fill="none"><path class="fwn-edge" d="{{ $road }}"/><path class="fwn-fill" d="{{ $road }}"/><path class="fwn-line" d="{{ $road }}"/></svg>
            @if (! $row['trouble'] && in_array($row['way'], ['both', 'out'], true))<svg class="fwn-lane is-o" viewBox="0 0 100 100" preserveAspectRatio="none" fill="none"><path class="fwn-o" d="{{ $road }}"/></svg>@endif
            @if (! $row['trouble'] && in_array($row['way'], ['both', 'in'], true))<svg class="fwn-lane is-i" viewBox="0 0 100 100" preserveAspectRatio="none" fill="none"><path class="fwn-i" d="{{ $road }}"/></svg>@endif
        </div>
    @endforeach
    <span class="fwn-home" aria-hidden="true">{{ $initials }}</span>
    @foreach ($live as $i => $row)
        <div class="fwn-end-of {{ $many && $i % 2 ? 'is-far' : '' }}" style="--y:{{ $middle($i) }}%">
            <span class="fwn-logo" aria-hidden="true" style="--c:{{ \Forumwright\Networks\Networks::ALL[$row['key']]['color'] }}">{!! \Forumwright\Networks\Networks::mark($row['key']) !!}@if ($row['trouble'])<b>!</b>@endif</span>
            <span class="fwn-words"><b>{{ $row['name'] }}</b><span dir="ltr">@if ($many)<i class="is-o"></i>{{ number_format($row['out']) }}<span class="sr-only"> out,</span> <i class="is-i"></i>{{ number_format($row['back']) }}<span class="sr-only"> back</span>@else{{ number_format($row['out']) }} out, {{ number_format($row['back']) }} back @endif</span></span>
        </div>
    @endforeach
</div>
