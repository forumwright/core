@props(['member' => null, 'size' => 40, 'online' => false, 'stacked' => false, 'alt' => null])
@php
    $size = max(16, min(256, (int) $size));
    $name = $alt ?? $member?->display_name ?? __('forumwright::toolkit.gone');
    $on = $online && \Forumwright\View\Kit::online($member);
    if ($on && $name !== '') {
        $name = __('forumwright::toolkit.online', ['name' => $name]);
    }
@endphp
<span {{ $attributes->class(['fwk-avatar', 'fwk-stacked' => $stacked])->merge($name === '' ? ['aria-hidden' => 'true'] : ['role' => 'img', 'aria-label' => $name]) }} style="--s: {{ $size }}px"><span class="fw-avatar">@if ($member?->avatar_path)<img src="{{ $member->avatarUrl() }}" alt="" width="{{ $size }}" height="{{ $size }}" loading="lazy" decoding="async">@else{{ $member ? $member->initials() : '?' }}@endif</span>@if ($on)<i></i>@endif</span>
