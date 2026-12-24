{{-- A course's cover: its picture, else a band in its colour with the first letter. --}}
@php $class ??= ''; @endphp
@if ($course->coverUrl())
    <img src="{{ $course->coverUrl() }}" alt="" loading="lazy" class="{{ $class }} object-cover">
@else
    <div aria-hidden="true" class="{{ $class }} grid place-items-center text-5xl font-extrabold text-white/90" style="background: radial-gradient(120% 140% at 85% 0%, color-mix(in oklab, {{ $course->color }}, white 25%) 0%, {{ $course->color }} 45%, #0b1530 100%)">{{ mb_strtoupper(mb_substr($course->title, 0, 1)) }}</div>
@endif
