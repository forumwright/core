<div class="pb-w pb-split">
    <div class="pb-shot">{{ $d->img($c['picture'], $layout === 'wide' ? '(max-width: 1200px) 100vw, 1160px' : '(max-width: 760px) 100vw, 580px') }}</div>
    <div>
        {{ $d->heading($c['heading']) }}
        {{ $d->line($c['line']) }}
        @if ($c['points'] !== [])<ul class="pb-points">@foreach ($c['points'] as $i => $rowPoint)<li><span>{{ $d->icon('check', 16, 3) }}</span><span{{ $d->ed("points.$i.text") }}>{{ $rowPoint['text'] }}</span></li>@endforeach</ul>@endif
        {{ $d->button($c['button']) }}
    </div>
</div>
