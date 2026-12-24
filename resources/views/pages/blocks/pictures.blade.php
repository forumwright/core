<div class="pb-w">
    @include('forumwright::pages.head')
    <div class="pb-pics" style="--n: {{ count($c['items']) }}">
        @foreach ($c['items'] as $i => $rowItem)
            <figure><div>{{ $d->img($rowItem['picture'], '(max-width: 760px) 100vw, 600px') }}</div>@if ($layout === 'words')<figcaption class="pb-on"><b{{ $d->ed("items.$i.label") }}>{{ $rowItem['label'] }}</b><strong{{ $d->ed("items.$i.caption") }}>{{ $rowItem['caption'] }}</strong><span{{ $d->ed("items.$i.text") }}>{!! nl2br(e($rowItem['text']), false) !!}</span></figcaption>@elseif ($rowItem['caption'] !== '')<figcaption{{ $d->ed("items.$i.caption") }}>{{ $rowItem['caption'] }}</figcaption>@endif</figure>
        @endforeach
    </div>
</div>
