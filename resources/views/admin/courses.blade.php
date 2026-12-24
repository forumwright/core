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
        <form wire:submit="save" class="fwa-stack">
            <x-filament::section>
                <x-slot name="heading">Uploads</x-slot>
                {{ $this->form }}
            </x-filament::section>
            <div class="fwa-actions"><x-filament::button type="submit">Save</x-filament::button></div>
        </form>
    </div>
</x-filament-panels::page>
