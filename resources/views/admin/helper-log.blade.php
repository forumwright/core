@php $looks = ['answered' => ['chat', '#2b59c3', ''], 'person' => ['hand', '#a35a00', 'is-wa'], 'waiting' => ['clock', '#7a4bc2', 'is-pu'], 'alone' => ['no', '#5b6678', 'is-mu']]; @endphp
<section class="fwh-card">
    <div class="fwh-log-head"><h2>What it did</h2>
        <div class="fwh-pills">@foreach (['' => 'All', 'answered' => 'Answered', 'person' => 'To a person', 'waiting' => 'Waiting', 'alone' => 'Left alone'] as $pill => $pillName)@continue($pill === 'waiting' && $m['waiting'] === 0 && $only !== 'waiting')<button type="button" aria-pressed="{{ $only === $pill ? 'true' : 'false' }}" wire:click="filter('{{ $pill }}')">{{ $pillName }}</button>@endforeach</div></div>
    @forelse ($list as $row)
        @php [$rowIcon, $rowColor, $rowClass] = $looks[$row['is']]; @endphp
        <div class="fwh-row fwh-did" wire:key="look-{{ $row['id'] }}">
            <div class="fwh-did-what">{!! $tile($rowIcon, $rowColor) !!}<div class="fwh-g"><b>@if ($row['url'])<a href="{{ $row['url'] }}"><bdi>{{ $row['title'] }}</bdi></a>@else{{ $row['title'] }}@endif</b><p class="fwh-s">@if ($row['by'])<bdi>{{ $row['by'] }}</bdi> · @endif{{ $row['at'] }}</p></div></div>
            <div class="fwh-did-why"><span class="fwh-pl {{ $rowClass }}">{{ $row['state'] }}</span><p class="fwh-s">{{ $row['why'] }}</p></div>
        </div>
    @empty
        <p class="fwh-s" style="padding:18px 0 4px;font-size:15px">{{ $only === '' ? 'Nothing yet. Each new post it looks at shows here, with what it did and why.' : 'Nothing here.' }}</p>
    @endforelse
    @if ($more)<button type="button" class="fwh-b" style="margin-top:8px" wire:click="more">Show more</button>@endif
    @if ($list !== [])<p class="fwh-s fwh-foot">Kept for 90 days.</p>@endif
</section>
