@props([
    'url',
    'color' => 'primary',
    'align' => 'center',
])
{{-- In the community's color. Laravel's black one is hard to see where a mail program turns the page dark. --}}
@php
    $top = app(\Forumwright\Mail\Letterhead::class);
    $c = $top->accent();
    $own = $color === 'primary' ? "background-color: {$c}; border-top: 8px solid {$c}; border-right: 18px solid {$c}; border-bottom: 8px solid {$c}; border-left: 18px solid {$c}; color: {$top->onAccent()};" : ''; // look: the same left and right, and mail programs don't know start and end
@endphp
<table class="action" align="{{ $align }}" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="{{ $align }}">
<table width="100%" border="0" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="{{ $align }}">
<table border="0" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td>
<a href="{{ $url }}" class="button button-{{ $color }}"@if ($own !== '') style="{{ $own }}"@endif target="_blank" rel="noopener">{!! $slot !!}</a>
</td>
</tr>
</table>
</td>
</tr>
</table>
</td>
</tr>
</table>
