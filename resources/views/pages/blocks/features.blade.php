<div class="pb-w">
    @include('forumwright::pages.head')
    <div class="pb-feats" style="--n: {{ $c['row'] !== '' ? substr($c['row'], 1) : (count($c['items']) === 4 || count($c['items']) === 2 ? 2 : 3) }}">
        @foreach ($c['items'] as $i => $rowItem)@php $rowImg = (string) $d->img($rowItem['picture'], '(max-width: 640px) 100vw, 580px'); @endphp
            <div class="pb-feat {{ $layout === 'cards' ? 'pb-card' : '' }}{{ $rowItem['marked'] ? ' is-marked' : '' }}{{ $rowImg !== '' ? ' has-pic' : '' }}">@if ($rowImg !== '')<div class="pb-cut">{!! $rowImg !!}</div>@elseif ($rowItem['icon'] !== 'none')<span class="pb-ic">{{ $d->icon($rowItem['icon'], 26) }}</span>@endif<div>@if ($rowItem['small'] !== '')<p><small{{ $d->ed("items.$i.small") }}>{{ $rowItem['small'] }}</small></p>@endif<h3><span{{ $d->ed("items.$i.title") }}>{{ $rowItem['title'] }}</span>@if ($rowItem['chip'] !== '') <em class="pb-{{ $rowItem['chip_color'] }}"{{ $d->ed("items.$i.chip") }}>{{ $rowItem['chip'] }}</em>@endif</h3><p{{ $d->ed("items.$i.text") }}>{{ $d->marked($rowItem['text']) }}</p>{{ $d->points($rowItem['points']) }}{{ $d->button($rowItem['button'], 'pb-bt', "items.$i.button") }}</div></div>
        @endforeach
    </div>
    @if ($c['points'] !== [])<div class="pb-card pb-checks">@if ($c['list'] !== '')<h3{{ $d->ed('list') }}>{{ $c['list'] }}</h3>@endif<ul class="pb-points is-plain">@foreach ($c['points'] as $i => $rowPoint)<li><span>{{ $d->icon('check', 18, 2.4) }}</span><span{{ $d->ed("points.$i.text") }}>{{ $d->marked($rowPoint['text']) }}</span></li>@endforeach</ul></div>@endif
</div>
