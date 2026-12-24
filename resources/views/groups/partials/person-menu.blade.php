{{-- ••• beside a member ($m), for whoever runs the group ($canManage: its owners and the site's admins; else a moderator, who may only take out plain members). The page needs one <livewire:forumwright.group-people>. Not in a course's own group: there the course decides who's in. --}}
@if ($group->course_id === null && $m->user_id !== $viewer?->id && ($canManage || $m->role === 'member'))
    @php
        $row = 'flex min-h-11 w-full items-center gap-3 rounded-lg px-3 py-2 text-start font-semibold hover:bg-fw-bg';
        $icon = fn (string $d) => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="shrink-0">'.$d.'</svg>';
        $choices = $canManage ? array_filter([
            'moderator' => $m->role === 'moderator' ? null : '<path d="M12 3 5 6v5.500c0 4.400 2.900 7.700 7 9.500 4.100-1.800 7-5.100 7-9.500V6z"/>',
            'member' => $m->role === 'member' ? null : '<path d="M18 20c0-2.800-2.200-5-5-5h-2c-2.800 0-5 2.200-5 5M12 11.500a4 4 0 1 0 0-8 4 4 0 0 0 0 8z"/>',
            'owner' => $m->role === 'owner' ? null : '<path d="M4 8l4 4 4-7 4 7 4-4-2 10H6z"/>',
        ]) : [];
    @endphp
    <details class="relative shrink-0" x-data x-on:click.outside="$el.removeAttribute('open')">
        <summary aria-label="{{ __('forumwright::groups.person_menu', ['name' => $m->user->display_name]) }}" class="grid size-11 cursor-pointer list-none place-items-center rounded-xl text-fw-muted hover:bg-fw-bg hover:text-fw-text [&::-webkit-details-marker]:hidden"><svg width="22" height="22" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="19" cy="12" r="2"/></svg></summary>
        <div class="fw-card absolute end-0 z-30 mt-1 w-64 max-w-[80vw] p-1.5 shadow-xl">
            @foreach ($choices as $do => $path)
                <button type="button" x-on:click="$el.closest('details').removeAttribute('open'); $dispatch('group-person', { id: {{ $m->user_id }}, do: '{{ $do }}' })" class="{{ $row }} text-fw-text">{!! $icon($path) !!}{{ __('forumwright::groups.make_'.$do.'_do') }}</button>
            @endforeach
            @if ($choices !== [])<hr class="mx-2 my-1 border-fw-line">@endif
            <button type="button" x-on:click="$el.closest('details').removeAttribute('open'); $dispatch('group-person', { id: {{ $m->user_id }}, do: 'remove' })" class="{{ $row }} text-fw-danger">{!! $icon('<path d="M15 19c0-2.200-1.800-4-4-4H7c-2.200 0-4 1.800-4 4M9 11a3.500 3.500 0 1 0 0-7 3.500 3.500 0 0 0 0 7zM16 11h6"/>') !!}{{ __('forumwright::groups.remove_do') }}</button>
        </div>
    </details>
@endif
