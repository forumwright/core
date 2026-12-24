<div class="pb-w {{ $layout === 'side' ? 'pb-split pb-top' : '' }}">
    <div class="pb-head-one">{{ $d->heading($c['heading']) }}{{ $d->line($c['line']) }}</div>
    <div class="pb-qs">
        @foreach ($c['items'] as $i => $rowItem)
            <details class="pb-card pb-q" @if ($i === 0) open @endif><summary><span{{ $d->ed("items.$i.q") }}>{{ $rowItem['q'] }}</span>{{ $d->icon('plus', 20) }}</summary><div class="pb-prose">{!! $rowItem['a'] !!}</div></details>
        @endforeach
    </div>
</div>
