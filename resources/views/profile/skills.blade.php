{{-- Skills of a profile by group: those with a level as bars, the others beside each other. $goesOn: the group that began above, so its name isn't said twice. --}}
@foreach ($groups as $category => $skills)
    @php [$bars, $plain] = collect($skills)->partition(fn ($s) => $s->level !== null); @endphp
    @if ($category !== ($goesOn ?? null))<p class="mt-4 text-xs font-bold uppercase tracking-[.08em] text-fw-muted">{{ $category }}</p>@endif
    @if ($bars->isNotEmpty())
        <ul class="mt-2 grid gap-2.5">
            @foreach ($bars as $s)
                <li>
                    <div class="flex items-baseline justify-between gap-2 text-sm"><span class="font-semibold text-fw-text">{{ $s->name }}</span><span class="text-fw-muted">{{ $s->level }}</span></div>
                    <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-fw-bg" role="meter" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $s->level }}" aria-label="{{ $s->name }}"><div class="h-full rounded-full" style="inline-size: {{ $s->level }}%; background: linear-gradient(90deg, var(--fw-accent), #8b5cf6)"></div></div>
                </li>
            @endforeach
        </ul>
    @endif
    @if ($plain->isNotEmpty())
        <ul class="mt-2 flex flex-wrap gap-1.5">
            @foreach ($plain as $s)<li class="max-w-full rounded-full border border-fw-line px-2.5 py-1 text-sm font-semibold break-words text-fw-text">{{ $s->name }}</li>@endforeach
        </ul>
    @endif
@endforeach
