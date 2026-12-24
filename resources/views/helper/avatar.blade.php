{{-- The AI helper's picture: a rounded square, where members have a circle. $user (or null), $size. --}}
@php $size ??= 44; @endphp
@if ($user?->avatar_path)
<img src="{{ $user->avatarUrl() }}" alt="" width="{{ $size }}" height="{{ $size }}" loading="lazy" decoding="async" style="flex:none;inline-size:{{ $size }}px;block-size:{{ $size }}px;object-fit:cover;border-radius:30%;box-shadow:0 8px 18px -10px rgba(15,26,46,.8)">
@else
<span aria-hidden="true" style="flex:none;display:grid;place-items:center;inline-size:{{ $size }}px;block-size:{{ $size }}px;color:#fff;border-radius:30%;background:radial-gradient(circle at 20% 10%,#5f8dff 0,transparent 60%),radial-gradient(circle at 95% 100%,#e85d75 0,transparent 55%),#16264a;box-shadow:inset 0 1px 0 rgba(255,255,255,.35),0 8px 18px -10px rgba(15,26,46,.8)">@include('forumwright::helper.icon', ['name' => 'mark', 'size' => (int) round($size * .56)])</span>
@endif
