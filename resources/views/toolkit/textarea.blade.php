@aware(['name' => null])
@props(['name' => null, 'value' => null])
@php
    $value ??= trim((string) $slot) === '' ? null : html_entity_decode((string) $slot, ENT_QUOTES);
    if (! \Forumwright\View\Kit::live($attributes)) { $value = \Forumwright\View\Kit::old($name, $value); }
@endphp
<textarea {{ $attributes->class('fw-input fwk-input')->merge(array_filter(['rows' => 3, 'name' => $name], fn ($v) => $v !== null)) }}>
{{ is_scalar($value) ? $value : '' }}</textarea>
