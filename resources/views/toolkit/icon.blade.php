{{-- Without a label it only decorates, and screen readers skip it. --}}
@props(['name', 'size' => 20, 'label' => null])
{{ \Forumwright\View\Icons::svg((string) $name, max(1, (int) $size), $attributes->merge($label === null ? [] : ['role' => 'img', 'aria-label' => $label])) }}
