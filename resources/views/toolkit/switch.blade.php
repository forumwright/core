{{-- Beside the box goes a hidden "_shown[]" with its name, so an unticked box comes back unticked and one in another form is left
     alone. Your request gets that extra "_shown"; the box's own name is missing when it's unticked, as always. In a search form
     (method GET) :old="false" keeps it out of the address. Two on one page with the same name: give each an id. --}}
@props(['label', 'help' => null, 'name' => null, 'checked' => false, 'value' => '1', 'old' => true])
@php
    use Forumwright\View\Kit;
    $keep = $old && $name !== null && ! Kit::live($attributes);
    if ($keep) {
        $was = Kit::ticked($name, $checked);
        $checked = is_array($was) ? in_array((string) $value, array_filter($was, is_string(...)), true) : (bool) $was;
    }
    $id = $help === null ? null : ($attributes->get('id') ?? 'fwk-'.substr(md5($name.$label), 0, 8)).'-help';
@endphp
<label class="fwk-switch"><span><b>{{ $label }}</b>@if ($help !== null)<small id="{{ $id }}">{{ $help }}</small>@endif</span>@if ($keep){{ Kit::shown($name, $attributes) }}@endif<input {{ $attributes->merge(array_filter(['type' => 'checkbox', 'role' => 'switch', 'aria-label' => $label, 'aria-describedby' => $id, 'name' => $name, 'value' => $value, 'checked' => (bool) $checked], fn ($v) => $v !== null)) }}><i></i></label>
