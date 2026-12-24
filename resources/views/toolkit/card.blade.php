@props(['title' => null, 'level' => 2, 'padding' => true])
@php $h = 'h'.max(2, min(6, (int) $level)); @endphp
<section {{ $attributes->class('fw-card fwk-card') }}>
    @if ($title !== null || isset($actions))<div class="fwk-card-top"><{{ $h }}>{{ $title }}</{{ $h }}>{{ $actions ?? '' }}</div>@endif
    <div @class(['fwk-card-in' => $padding])>{{ $slot }}</div>
</section>
