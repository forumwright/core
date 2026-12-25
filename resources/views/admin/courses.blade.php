<x-filament-panels::page>
    <x-forumwright::admin.hero :hero="$hero" />
    <div class="fwa-stack">
        <x-filament::section>
            <x-slot name="heading">Courses</x-slot>
            @if ($courses->isEmpty())
                <p class="fwa-note">No courses yet. Members with “Create courses” (Roles) start one from the Courses page.</p>
            @else
                <div style="overflow-x:auto">
                    <table class="fwa-table" style="width:100%;min-width:40rem;border-collapse:collapse;font-size:14px">
                        <thead><tr style="text-align:start;color:var(--gray-500);font-size:12px">
                            <th style="text-align:start;padding:8px">Course</th><th style="text-align:start;padding:8px">Status</th><th style="text-align:start;padding:8px">Access</th><th style="text-align:start;padding:8px">Lessons</th><th style="text-align:start;padding:8px">Students</th><th style="text-align:start;padding:8px">By</th><th></th>
                        </tr></thead>
                        <tbody>
                            @foreach ($courses as $c)
                                <tr style="border-top:1px solid var(--gray-200)">
                                    <td style="padding:10px 8px"><a href="{{ $c->url() }}" style="font-weight:700">{{ $c->title }}</a></td>
                                    <td style="padding:10px 8px">{{ ucfirst($c->status) }}</td>
                                    <td style="padding:10px 8px">{{ ['open' => 'Every member', 'group' => 'A group', 'paid' => 'Paid'][$c->access] ?? $c->access }}</td>
                                    <td style="padding:10px 8px">{{ $c->lessons_count }}</td>
                                    <td style="padding:10px 8px">{{ number_format($c->students_count) }}</td>
                                    <td style="padding:10px 8px">{{ $c->creator?->display_name ?? '—' }}</td>
                                    <td style="padding:10px 8px;text-align:end"><a href="{{ route('forumwright.courses.build', $c->slug) }}">Builder</a> · <a href="{{ route('forumwright.courses.students', $c->slug) }}">Students</a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>
 @if ($deleted->isNotEmpty())
            <x-filament::section collapsible collapsed>
                <x-slot name="heading">Deleted courses</x-slot>
                <p class="fwa-note">Everything in them is gone. The title stays, so sales and certificates still say what they were for. If the title has to go too, because it names someone, say, remove it here. Certificates people already have keep their words.</p>
                @foreach ($deleted as $d)<div wire:key="d-{{ $d->id }}" style="display:flex;flex-wrap:wrap;align-items:center;gap:6px 12px;margin-top:12px;font-size:14px;overflow-wrap:anywhere"><span>{{ $d->title }} · {{ \Forumwright\Members\Zones::atSite($d->updated_at)?->toFormattedDateString() }}</span><x-filament::button size="sm" color="danger" outlined type="button" wire:click="blankTitle({{ $d->id }})" data-fw-confirm="Remove the title of this deleted course? Sales then say “a deleted course”, and its old address no longer answers. This can’t be undone." data-fw-confirm-ok="Remove the title" data-fw-confirm-danger>Remove the title</x-filament::button></div>@endforeach
            </x-filament::section>
        @endif
        <form wire:submit="save" class="fwa-stack">
            <x-filament::section>
                <x-slot name="heading">Uploads</x-slot>
                {{ $this->form }}
            </x-filament::section>
            <div class="fwa-actions"><x-filament::button type="submit">Save</x-filament::button></div>
        </form>
    </div>
</x-filament-panels::page>
