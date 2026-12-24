{{-- A picture (or initials) with the network they write from. --}}
<span class="fw-net-av">@include('forumwright::partials.avatar', ['user' => $user, 'size' => $size])@include('forumwright::networks.logo', ['key' => $via, 's' => $size >= 38 ? 22 : 17, 'square' => true])</span>
