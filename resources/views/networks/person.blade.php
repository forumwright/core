{{-- Someone who wrote from another network. $someone: ['user', 'network', 'name' (of the network or server), 'url', 'blocked', 'may'] --}}
@include('forumwright::networks.styles')
<section id="person" class="fw-card scroll-mt-24 p-4">
    <div class="flex items-center gap-3.5">
        @include('forumwright::networks.avatar', ['user' => $someone['user'], 'size' => 48, 'via' => $someone['network']])
        <div class="min-w-0"><h2 class="truncate text-[17px] font-bold text-fw-text">{{ $someone['user']->display_name }}</h2><p class="text-sm text-fw-muted">{{ __('forumwright::networks.person_on', ['network' => $someone['name']]) }}</p></div>
    </div>
    <p class="my-3 text-[15px] leading-normal text-fw-muted">{{ $someone['blocked'] ? __('forumwright::networks.person_blocked') : __('forumwright::networks.person_text') }}</p>
    @if ($someone['url'])<p class="mb-3 text-[15px]"><a href="{{ $someone['url'] }}" target="_blank" rel="noopener nofollow" class="font-bold">{{ __('forumwright::networks.person_there') }}</a></p>@endif
    @if ($someone['may'])
        <div class="flex flex-wrap gap-2">
            <form method="POST" action="{{ route('forumwright.networks.person', $someone['user']->id) }}">@csrf<button name="do" value="{{ $someone['blocked'] ? 'unblock' : 'block' }}" class="fw-btn fw-btn-ghost"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="8.5"/><path d="M6 6l12 12"/></svg>{{ $someone['blocked'] ? __('forumwright::networks.unblock') : __('forumwright::networks.block') }}</button></form>
            <form method="POST" action="{{ route('forumwright.networks.person', $someone['user']->id) }}" onsubmit="return confirm(@js(__('forumwright::networks.remove_sure')))">@csrf<button name="do" value="remove" class="fw-btn fw-btn-ghost"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/></svg>{{ __('forumwright::networks.remove_all') }}</button></form>
        </div>
    @endif
</section>
