@php $picture = $layout === 'plain' ? '' : $d->img($c['picture'], $layout === 'beside' ? '(max-width: 760px) 100vw, 560px' : '100vw'); @endphp
@if ($layout === 'behind')<div class="pb-back" aria-hidden="true">{{ $picture }}<span class="pb-dusk" style="opacity: {{ round($c['shade'] / 100, 2) }}"></span></div>@endif
<div class="pb-w {{ $layout === 'beside' ? 'pb-split' : '' }}">
    <div>
        {{ $d->heading($c['heading'], 'pb-h0') }}
        {{ $d->line($c['line'], 'pb-l0') }}
        <div class="pb-buttons">{{ $d->button($c['button'], $layout === 'behind' ? 'pb-bw' : 'pb-b1') }}{{ $d->button($c['second'], $layout === 'behind' ? 'pb-bg' : 'pb-bo', 'second') }}</div>
        @if ($c['here'] && $layout !== 'center' && ($now['count'] ?? 0) > 0)
            <p class="pb-here">@include('forumwright::pages.faces', ['people' => $now['people']->take(5), 'size' => 34])<span class="pb-live" aria-hidden="true"></span>{{ trans_choice('forumwright::pages.here_now', $now['count'], ['count' => number_format($now['count'])]) }}</p>
        @endif
    </div>
    @if (in_array($layout, ['beside', 'center'], true) && (string) $picture !== '')<div class="pb-shot">{{ $picture }}</div>@endif
</div>
