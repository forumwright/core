@php
    $shown = array_filter($numbers, fn ($n) => $n !== null);
    $wait = fn (int $m): string => $m < 60 ? __('forumwright::pages.time_min', ['n' => $m]) : ($m < 2880 ? __('forumwright::pages.time_hours', ['n' => (int) round($m / 60)]) : __('forumwright::pages.time_days', ['n' => (int) round($m / 1440)]));
@endphp
@if ($shown !== [] || $d->editing)
    <div class="pb-w">
        @if ($layout === 'cards' && ($c['heading'] !== '' || $d->editing))<div class="pb-head">{{ $d->heading($c['heading']) }}</div>@endif
        <dl class="pb-nums {{ $layout === 'row' ? 'pb-card' : '' }}" style="--n: {{ max(1, count($shown)) }}">
            @foreach ($shown as $k => $n)<div class="{{ $layout === 'cards' ? 'pb-card' : '' }}"><dt>{{ trans_choice('forumwright::pages.count_'.$k, $k === 'answer' ? 1 : $n) }}</dt><dd>{{ $k === 'answer' ? $wait($n) : number_format($n) }}</dd></div>@endforeach
        </dl>
    </div>
@endif
