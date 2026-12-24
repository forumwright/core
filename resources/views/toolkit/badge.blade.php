@props(['tone' => 'neutral', 'icon' => null])
@php $tone = \Forumwright\View\Kit::pick('badge', 'tone', $tone, 'neutral', 'accent', 'ok', 'danger'); @endphp
<span {{ $attributes->class(['fwk-badge', 'fwk-'.$tone]) }}>@if ($icon){{ \Forumwright\View\Icons::svg($icon, 13) }}@endif{{ $slot }}</span>
