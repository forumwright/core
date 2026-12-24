{{-- Two fields with the same name on one page: give the control inside each an id of its own, <x-fw::input id="shipping-name" />. The label, help and mistake follow it.
     What was typed and what was wrong go by the name, so two forms on one page need different names. --}}
@props(['label', 'name' => null, 'help' => null, 'error' => null])
@php
    use Forumwright\View\Kit;
    $error ??= $name !== null && isset($errors) ? ($errors->first(Kit::key($name)) ?: null) : null;
    $id = 'fwk-'.\Illuminate\Support\Str::slug(str_replace(['[', ']', '.'], '-', (string) ($name ?? $label)));
    [$control, $for] = Kit::tie((string) $slot, $id, array_values(array_filter([$help !== null ? 'help' : null, $error !== null ? 'error' : null])), $error !== null);
@endphp
<div {{ $attributes->class('fwk-field') }}>
    <label for="{{ $for }}">{{ $label }}</label>
    {!! $control !!}
    @if ($help !== null)<p class="fwk-help" id="{{ $for }}-help">{{ $help }}</p>@endif
    @if ($error !== null)<p class="fw-error fwk-error" id="{{ $for }}-error" role="alert">{{ $error }}</p>@endif
</div>
