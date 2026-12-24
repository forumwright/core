@php $roles = app(\Forumwright\Access\AccessResolver::class)->rolesFor($getRecord()); @endphp
<div class="fwa" style="display: flex; flex-wrap: wrap; gap: 4px; padding: 8px 12px">
    @forelse ($roles as $role)
        <span class="fwa-chip"><span class="fwa-dot" style="width: 8px; height: 8px; background: {{ $role->color }}"></span>{{ $role->name }}</span>
    @empty
        <span class="fwa-muted">—</span>
    @endforelse
</div>
