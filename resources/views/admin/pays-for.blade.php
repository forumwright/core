{{-- What a member pays for, before somebody shuts them out. --}}
<span style="display: block; font-weight: 600; margin-bottom: 4px">{{ $name }} pays for {{ $pays['count'] }} {{ \Illuminate\Support\Str::plural('group', $pays['count']) }}</span>
@foreach ($pays['lines'] as $line)<span style="display: block; font-weight: 400; overflow-wrap: anywhere">{{ $line }}</span>@endforeach
