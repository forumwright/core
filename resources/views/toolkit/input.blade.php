@aware(['name' => null])
@props(['name' => null, 'value' => null, 'type' => 'text'])
@php if (! in_array($type, ['password', 'file'], true) && ! \Forumwright\View\Kit::live($attributes)) { $value = \Forumwright\View\Kit::old($name, $value); } @endphp
<input {{ $attributes->class('fw-input fwk-input')->merge(array_filter(['type' => $type, 'name' => $name, 'value' => $type === 'password' || ! is_scalar($value) ? null : (string) $value], fn ($v) => $v !== null)) }}>
