<div class="pb-w">
    @include('forumwright::pages.head')
    <div class="pb-feats" style="--n: {{ count($c['items']) === 4 || count($c['items']) === 2 ? 2 : 3 }}">
        @foreach ($c['items'] as $i => $rowItem)
            <div class="pb-feat {{ $layout === 'cards' ? 'pb-card' : '' }}"><span class="pb-ic">{{ $d->icon($rowItem['icon'], 26) }}</span><div><h3{{ $d->ed("items.$i.title") }}>{{ $rowItem['title'] }}</h3><p{{ $d->ed("items.$i.text") }}>{!! nl2br(e($rowItem['text']), false) !!}</p>{{ $d->button($rowItem['button'], 'pb-bt', "items.$i.button") }}</div></div>
        @endforeach
    </div>
</div>
