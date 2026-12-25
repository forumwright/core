{{-- One row of a menu: an icon, the words, something small at the end (end-label says it in words for screen readers). Every row has an icon, so the words stand in one column. --}}
@props(['icon' => null, 'href' => null, 'active' => null, 'end' => null, 'endLabel' => null])
@php
    use Forumwright\View\{Icons, Kit};
    use Illuminate\Support\HtmlString;
    $to = $href === null ? null : Kit::href($href);
    // Without being told, it knows by its address whether you're on that page.
    $here = match (true) {
        is_bool($active) => $active,
        $active !== null => request()->routeIs($active),
        default => $to !== null && rtrim((string) preg_replace('/[?#].*$/s', '', str_starts_with($to, '/') ? url($to) : $to), '/') === rtrim(request()->url(), '/'),
    };
    $attributes = $attributes->class('fwk-link')->merge(array_filter(['aria-current' => $here ? 'page' : null]));
    $inside = new HtmlString(Icons::orPlain($icon).'<span>'.$slot.'</span>'
        .($end === null ? '' : ' <span class="fwk-link-end"'.($endLabel === null ? '>' : ' aria-hidden="true">').e($end).'</span>')
        .($endLabel === null ? '' : ' <span class="sr-only">'.e($endLabel).'</span>'));
@endphp
@if ($href !== null)
<a @if ($to !== null) href="{{ $to }}" @else role="link" aria-disabled="true" @endif {{ $attributes }}>{{ $inside }}</a>
@else
<button {{ $attributes->merge(['type' => 'button']) }}>{{ $inside }}</button>
@endif
