<div class="pb-w">
    {{ $d->heading($c['heading']) }}
    <div class="{{ $layout === 'two' ? 'pb-cols' : '' }}"><div class="pb-prose">{!! $c['text'] !!}</div>@if ($layout === 'two')<div class="pb-prose">{!! $c['more'] !!}</div>@endif</div>
</div>
