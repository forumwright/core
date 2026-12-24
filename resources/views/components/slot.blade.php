@props(['name'])
{{-- A named place extensions fill (Extend\View::slot). Htmlable, so {{ }} prints it as is. --}}
{{ app(\Forumwright\View\Slots::class)->render($name, $attributes->getAttributes()) }}
