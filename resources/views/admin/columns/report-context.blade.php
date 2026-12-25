<div class="fwa" style="display: flex; flex-direction: column; gap: 8px">
    @foreach ($context as $m)
        <p style="margin: 0; padding: 8px 10px; border-radius: 10px; {{ $m->id === $report->subject_id ? 'background: color-mix(in oklab, var(--danger-500) 10%, transparent); font-weight: 600' : 'color: var(--fwa-muted)' }}">
            <strong>{{ $m->author?->display_name ?? 'Deleted member' }}</strong> · {{ \Forumwright\Members\Zones::atSite($m->created_at)?->format('M j, H:i') }}<br>
            {{ $m->deleted_at ? 'Message deleted' : ($m->body !== '' ? $m->body : '[picture]') }}
        </p>
    @endforeach
</div>
