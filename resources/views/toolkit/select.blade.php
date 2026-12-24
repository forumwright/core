@aware(['name' => null])
@props(['name' => null, 'value' => null, 'options' => [], 'placeholder' => null])
@php
    if (! \Forumwright\View\Kit::live($attributes)) { $value = \Forumwright\View\Kit::old($name, $value); }
    $picked = array_map(strval(...), array_filter(is_iterable($value) ? collect($value)->all() : [$value], is_scalar(...)));
@endphp
<select {{ $attributes->class('fw-input fwk-input')->merge(array_filter(['name' => $name], fn ($v) => $v !== null)) }}>
    @if ($placeholder !== null)<option value="">{{ $placeholder }}</option>@endif
    @foreach ($options as $key => $text)
        @if (is_iterable($text))<optgroup label="{{ $key }}">@foreach ($text as $k => $t)<option value="{{ $k }}" @selected(in_array((string) $k, $picked, true))>{{ $t }}</option>@endforeach</optgroup>
        @else<option value="{{ $key }}" @selected(in_array((string) $key, $picked, true))>{{ $text }}</option>
        @endif
    @endforeach
    {{ $slot }}
</select>
