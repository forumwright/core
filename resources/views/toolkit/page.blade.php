@props(['title', 'text' => null, 'back' => null, 'backLabel' => null])
@php $to = $back === null ? null : \Forumwright\View\Kit::href($back); @endphp
<div {{ $attributes->class('fwk-page') }}>
    <div class="fwk-page-top">
        <div>@if ($to !== null)<a class="fwk-back" href="{{ $to }}">{{ \Forumwright\View\Icons::svg('chevron-left', 16) }}{{ $backLabel ?? __('forumwright::toolkit.back') }}</a>@endif<h1>{{ $title }}</h1>@if ($text !== null)<p>{{ $text }}</p>@endif</div>
        {{ $actions ?? '' }}
    </div>
    {{ $slot }}
</div>
