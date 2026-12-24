@props(['tone' => 'info', 'title' => null, 'icon' => null])
@php $tone = \Forumwright\View\Kit::pick('notice', 'tone', $tone, 'info', 'ok', 'danger'); @endphp
<div {{ $attributes->class(['fwk-notice', 'fwk-'.$tone])->merge(['role' => $tone === 'danger' ? 'alert' : 'status']) }}>{{ \Forumwright\View\Icons::svg($icon ?? ['info' => 'info', 'ok' => 'check', 'danger' => 'warning'][$tone], 21) }}<div>@if ($title !== null)<b>{{ $title }}</b>@endif{{ $slot }}</div></div>
