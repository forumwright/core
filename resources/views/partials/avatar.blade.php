@php $size = $size ?? 40; @endphp
<span class="fw-avatar" style="inline-size: {{ $size }}px; block-size: {{ $size }}px; align-self: flex-start; font-size: {{ max(11, (int) ($size * 0.38)) }}px" aria-hidden="true">
    @if ($user->avatar_path)
        <img src="{{ $user->avatarUrl() }}" alt="" width="{{ $size }}" height="{{ $size }}" loading="lazy" decoding="async">
    @else
        {{ $user->initials() }}
    @endif
</span>
