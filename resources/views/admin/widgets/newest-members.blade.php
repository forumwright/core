<x-filament-widgets::widget>
    <x-filament::section>
        <x-slot name="heading">Newest members</x-slot>
        @if (\Forumwright\Admin\Resources\Members\MembersResource::canViewAny())
            <x-slot name="afterHeader"><a class="fwd-link" href="{{ \Forumwright\Admin\Resources\Members\MembersResource::getUrl() }}">All members</a></x-slot>
        @endif
        <ul class="fwd-list">
            @forelse ($this->members() as $u)
                <li>
                    @include('forumwright::admin.widgets.partials.face', ['user' => $u])
                    <span class="fwd-list-main"><a href="{{ route('forumwright.profile', $u->handle) }}" target="_blank" class="fwd-list-title">{{ $u->display_name }}</a><span class="fwd-muted fwd-small"><bdi dir="ltr">{{ '@'.$u->handle }}</bdi> · joined {{ $u->created_at?->diffForHumans() }}</span></span>
                </li>
            @empty
                <li class="fwd-muted">No members yet.</li>
            @endforelse
        </ul>
    </x-filament::section>
</x-filament-widgets::widget>
