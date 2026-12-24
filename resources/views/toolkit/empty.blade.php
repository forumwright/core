@props(['title', 'text' => null, 'icon' => null, 'level' => 2])
@php $drawing = $icon ? (string) \Forumwright\View\Icons::svg($icon, 34) : ''; $h = 'h'.max(2, min(6, (int) $level)); @endphp
<div {{ $attributes->class('fwk-empty') }}>@if ($drawing !== '')<span>{!! $drawing !!}</span>@endif<{{ $h }}>{{ $title }}</{{ $h }}>@if ($text !== null)<p>{{ $text }}</p>@endif{{ $slot }}</div>
