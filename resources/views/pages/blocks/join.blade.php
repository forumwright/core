@if ($layout === 'picture')<div class="pb-back" aria-hidden="true">{{ $d->img($c['picture']) }}<span class="pb-night"></span></div>@endif
<div class="pb-w">
    {{ $d->heading($c['heading'], 'pb-hj') }}
    {{ $d->line($c['line'], 'pb-lj') }}
    <div class="pb-buttons">{{ $d->button($c['button'], 'pb-bw') }}{{ $d->button($c['second'], 'pb-bg', 'second') }}</div>
</div>
