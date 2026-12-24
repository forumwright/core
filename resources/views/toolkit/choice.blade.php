{{-- Beside the box goes a hidden "_shown[]" with its name, so an unticked box comes back unticked and one in another form is left
     alone. Your request gets that extra "_shown"; the box's own name is missing when it's unticked, as always. Only type="checkbox" needs it. In a search form
     (method GET) :old="false" keeps it out of the address. Two on one page with the same name: give each an id. --}}
@props(['label', 'name' => null, 'options' => [], 'value' => null, 'type' => 'radio', 'help' => null, 'error' => null, 'old' => true])
@php
    use Forumwright\View\Kit;
    $type = Kit::pick('choice', 'type', $type, 'radio', 'checkbox');
    $error ??= $name !== null && isset($errors) ? ($errors->first(Kit::key($name)) ?: null) : null;
    $keep = $old && $name !== null && ! Kit::live($attributes);
    if ($keep) { $value = $type === 'checkbox' ? Kit::ticked($name, $value) : Kit::old($name, $value); }
    $picked = array_map(strval(...), array_filter(is_iterable($value) ? collect($value)->all() : [$value], is_scalar(...)));
    $on = $attributes->filter(fn ($v, $k) => (bool) preg_match('/^(wire:|x-|@|disabled$|required$|form$)/', $k));
    $id = $attributes->get('id') ?? 'fwk-'.\Illuminate\Support\Str::slug(str_replace(['[', ']', '.'], '-', (string) ($name ?? $label)));
    $group = $name ?? $id;
    $about = implode(' ', array_filter([$help !== null ? $id.'-help' : null, $error !== null ? $id.'-error' : null]));
@endphp
<fieldset {{ $attributes->except(array_keys($on->getAttributes()))->class('fwk-choice')->merge(array_filter(['role' => $type === 'radio' ? 'radiogroup' : null, 'aria-describedby' => $about ?: null])) }}>
    <legend>{{ $label }}</legend>
    @if ($keep && $type === 'checkbox'){{ Kit::shown($name, $attributes) }}@endif
    @foreach ($options as $key => $text)
        <label><input type="{{ $type }}" name="{{ $type === 'checkbox' && ! str_ends_with($group, '[]') ? $group.'[]' : $group }}" value="{{ $key }}" @checked(in_array((string) $key, $picked, true)) {{ $on }}>{{ $text }}</label>
    @endforeach
    @if ($help !== null)<p class="fwk-help" id="{{ $id }}-help">{{ $help }}</p>@endif
    @if ($error !== null)<p class="fw-error fwk-error" id="{{ $id }}-error" role="alert">{{ $error }}</p>@endif
</fieldset>
