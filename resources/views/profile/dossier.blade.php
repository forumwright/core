{{-- The professional side of a profile (Forumwright\Profiles\Dossiers): only what this viewer may see is here. --}}
@php
    use Forumwright\Profiles\Dossiers;
    $d = $dossier;
    $tl = $d['timeline'];
    $icon = [
        'role' => '<path d="M4 8h16v11H4zM9 8V5h6v3M4 13h16"/>',
        'work' => '<path d="M4 8h16v11H4zM9 8V5h6v3"/>',
        'education' => '<path d="m3 9 9-5 9 5-9 5zM7 11v5c3 2 7 2 10 0v-5"/>',
        'cert' => '<circle cx="12" cy="9" r="5"/><path d="m9 13-2 8 5-3 5 3-2-8"/>',
        'web' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18"/>',
        'linkedin' => '<rect x="3" y="3" width="18" height="18" rx="3"/><path d="M8 10v7M8 7v.01M12 17v-4a2 2 0 0 1 4 0v4M12 10v7"/>',
        'github' => '<path d="M9 19c-4 1.5-4-2-6-2m12 4v-3.5c0-1 .1-1.4-.5-2 2.8-.3 5.5-1.4 5.5-6a4.6 4.6 0 0 0-1.3-3.2 4.2 4.2 0 0 0-.1-3.2s-1-.3-3.4 1.3a11.6 11.6 0 0 0-6 0C6.8 2.8 5.8 3.1 5.8 3.1a4.2 4.2 0 0 0-.1 3.2A4.6 4.6 0 0 0 4.4 9.5c0 4.6 2.7 5.7 5.5 6-.6.6-.6 1.2-.5 2V21"/>',
        'gitlab' => '<path d="m12 21-9-7 3-10 3 7h6l3-7 3 10z"/>',
        'x' => '<path d="M4 4l16 16M20 4 4 20"/>',
        'mastodon' => '<path d="M20 11c0 5-3 7-8 7-1.6 0-3-.3-4-.7 0 1.7 1.5 2.7 4 2.7M4 11V9c0-3 2-5 8-5s8 2 8 5v2c0 2.5-1 4-8 4s-8-1.5-8-4z"/>',
        'instagram' => '<rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><path d="M17.5 6.5v.01"/>',
        'youtube' => '<rect x="2" y="5" width="20" height="14" rx="4"/><path d="m10 9 5 3-5 3z"/>',
        'dribbble' => '<circle cx="12" cy="12" r="9"/><path d="M5 6c4 3 9 4 15 3M3 13c5-2 11-1 15 7M9 3c3 4 5 10 6 18"/>',
        'behance' => '<path d="M3 7h6a3 3 0 0 1 0 6H3zM3 13h7a3 3 0 0 1 0 6H3zM14 9h6M14 15h7a3.5 3.5 0 1 0-7 0 3.5 3.5 0 0 0 6 2"/>',
    ];
    $svg = fn (string $name, int $size = 18) => '<svg width="'.$size.'" height="'.$size.'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.($icon[$name] ?? $icon['web']).'</svg>';
    // Certificates earned here (Pro) stand with the ones the member added, for whoever may see that section.
    $earned = $d['sees_certificates'] ? trim(app(\Forumwright\View\Slots::class)->render('profile.certificates', ['member' => $user])->toHtml()) : '';
    $hasMain = $earned !== '' || $d['headline'] || $d['role'] || $d['open_to'] !== [] || $tl !== null || $d['certificates'] !== null;
    $hasSide = $d['skills'] !== null || $d['languages'] !== null || $d['links'] !== null;
@endphp

@if ($d['empty'] && $earned === '')
    @if ($canEditDossier)
        @php $reads = $isSelf && app(Dossiers::class)->canReadResumes($user); @endphp
        <section class="mt-5 fw-card flex flex-wrap items-center gap-4 p-5 sm:p-6" aria-labelledby="dossier-title">
            <span class="grid size-12 shrink-0 place-items-center rounded-2xl bg-fw-accent-soft text-fw-accent">{!! $svg('role', 24) !!}</span>
            <div class="min-w-0 flex-[1_1_18rem]">
                <h2 id="dossier-title" class="text-lg font-bold text-fw-text">{{ __('forumwright::dossier.title') }}</h2>
                <p class="mt-0.5 text-fw-muted">{{ __($reads ? 'forumwright::resume.empty_self' : 'forumwright::dossier.empty_self') }}</p>
            </div>
            @if ($reads)
                <div class="flex flex-wrap gap-2.5">
                    <a href="{{ route('forumwright.settings.resume') }}" class="fw-btn fw-btn-primary">@include('forumwright::partials.resume-icon', ['name' => 'up', 'size' => 19]){{ __('forumwright::resume.read_mine') }}</a>
                    <a href="{{ route('forumwright.settings.dossier') }}" class="fw-btn fw-btn-ghost">{{ __('forumwright::resume.from_scratch') }}</a>
                </div>
            @else
                <a href="{{ route('forumwright.settings.dossier', $isSelf ? [] : ['member' => $user->handle]) }}" class="fw-btn fw-btn-primary">{{ __('forumwright::dossier.empty_self_cta') }}</a>
            @endif
        </section>
    @endif
@else
<section class="mt-5" aria-labelledby="dossier-title">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2 px-1">
        <h2 id="dossier-title" class="text-sm font-bold uppercase tracking-[.08em] text-fw-muted">{{ __('forumwright::dossier.title') }}</h2>
        @if ($canEditDossier)
            <div class="flex flex-wrap gap-2">
                @if ($isSelf && app(Dossiers::class)->canMakeResumes($user))<a href="{{ route('forumwright.settings.resume.make') }}" class="fw-btn fw-btn-primary !py-1.5 text-sm">@include('forumwright::partials.resume-icon', ['name' => 'file', 'size' => 17]){{ __('forumwright::resume.make_title') }}</a>@endif
                <a href="{{ route('forumwright.settings.dossier', $isSelf ? [] : ['member' => $user->handle]) }}" class="fw-btn fw-btn-ghost !py-1.5 text-sm">{{ __('forumwright::dossier.edit') }}</a>
            </div>
        @endif
    </div>

    <div class="grid gap-5 {{ $hasMain && $hasSide ? 'lg:grid-cols-[minmax(0,1fr)_21rem]' : '' }}">
        @if ($hasMain)
        <div class="grid min-w-0 content-start gap-5">
            @if ($d['headline'] || $d['role'] || $d['open_to'] !== [])
                <div class="fw-card relative overflow-hidden p-5 sm:p-6">
                    <div aria-hidden="true" class="pointer-events-none absolute -end-16 -top-16 size-48 rounded-full opacity-60" style="background: radial-gradient(closest-side, var(--fw-accent-soft), transparent)"></div>
                    @if ($d['headline'])<p class="relative text-xl font-bold leading-snug text-fw-text sm:text-2xl">{{ $d['headline'] }}</p>@endif
                    @if ($d['role'])<p class="relative mt-2 flex items-center gap-2 font-semibold text-fw-text"><span class="text-fw-accent">{!! $svg('role') !!}</span>{{ $d['role'] }}</p>@endif
                    @if ($d['open_to'] !== [])
                        <div class="relative mt-4 flex flex-wrap items-center gap-2">
                            <span class="text-sm font-semibold text-fw-muted">{{ __('forumwright::dossier.open_to') }}</span>
                            @foreach ($d['open_to'] as $o)
                                <span class="inline-flex items-center gap-1.5 rounded-full bg-[color-mix(in_srgb,#16a34a_14%,transparent)] px-3 py-1 text-sm font-bold text-[#15803d] dark:text-[#6fdc9b]"><span class="size-2 rounded-full bg-current"></span>{{ $o }}</span>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endif

            @if ($tl !== null)
                <div class="fw-card p-5 sm:p-6">
                    <h3 class="text-lg font-bold text-fw-text">{{ __('forumwright::dossier.timeline') }}</h3>
                    @if ($tl['bars'] !== [])
                        {{-- At a glance: each job and degree across the years; overlaps sit in their own lane, long empty stretches are folded. --}}
                        <div data-fw-scroll-hint="reverse" class="mt-4 flex flex-row-reverse overflow-x-auto pb-1">{{-- reversed: where it scrolls (phones), it opens on the latest years --}}
                            <div class="min-w-[34rem] shrink-0 grow">
                                <div class="relative" style="block-size: {{ $tl['lanes'] * 34 }}px">
                                    @foreach ($tl['years'] as $y)<span aria-hidden="true" class="absolute inset-y-0 -bottom-2 border-s border-fw-line opacity-60" style="inset-inline-start: {{ $y['left'] }}%"></span>@endforeach
                                    @foreach ($tl['breaks'] as $gap)
                                        <span aria-hidden="true" class="absolute inset-y-0 -bottom-2 rounded-md" style="inset-inline-start: calc({{ $gap['left'] }}% + 6px); inline-size: calc({{ $gap['width'] }}% - 12px); background: repeating-linear-gradient(135deg, color-mix(in srgb, var(--fw-muted) 45%, transparent) 0 1.5px, transparent 1.5px 7px)"></span>
                                    @endforeach
                                    @foreach ($tl['bars'] as $bar)
                                        @php
                                            $e = $bar['entry'];
                                            $edu = $e->kind === 'education';
                                            $ink = $edu ? 'text-[#5b21b6] dark:text-[#ddd6fe]' : 'text-fw-accent';
                                            $name = $e->org ?: $e->title;
                                        @endphp
                                        <div class="absolute flex h-7 items-center overflow-clip rounded-lg text-xs font-bold {{ $bar['label'] === 'in' ? 'px-2 ' : '' }}{{ $ink }}"
                                             style="inset-inline-start: {{ $bar['left'] }}%; inline-size: calc({{ $bar['width'] }}% - 2px); inset-block-start: {{ $bar['lane'] * 34 }}px; background: {{ $edu ? 'color-mix(in srgb, #8b5cf6 26%, var(--fw-surface))' : 'color-mix(in srgb, var(--fw-accent) 26%, var(--fw-surface))' }}; border-inline-start: 3px solid {{ $edu ? '#8b5cf6' : 'var(--fw-accent)' }}"
                                             title="{{ $e->title }}{{ $e->org ? ' · '.$e->org : '' }}">
                                            @if ($bar['label'] === 'in')<span class="sticky start-2 min-w-0"><span dir="auto" class="block truncate">{{ $name }}</span></span>@endif
                                        </div>
                                        @if ($bar['label'] !== 'in')
                                            <span class="absolute flex h-7 max-w-[34%] items-center text-xs font-bold {{ $ink }}" style="{{ $bar['label'] === 'after' ? 'inset-inline-start: calc('.($bar['left'] + $bar['width']).'%)' : 'inset-inline-end: calc('.(100 - $bar['left']).'% + 2px)' }}; inset-block-start: {{ $bar['lane'] * 34 }}px"><span dir="auto" class="truncate rounded bg-fw-surface px-1 leading-5">{{ $name }}</span></span>{{-- its own background: it may cross a break --}}
                                        @endif
                                    @endforeach
                                </div>
                                <div class="relative mt-2 h-6 border-t border-fw-line text-xs text-fw-muted">
                                    @foreach ($tl['years'] as $y)<span class="absolute top-1.5 ps-1" style="inset-inline-start: {{ $y['left'] }}%">{{ $y['year'] }}</span>@endforeach
                                    @foreach ($tl['breaks'] as $gap)<span class="absolute top-1.5 truncate text-center italic" style="inset-inline-start: {{ $gap['left'] }}%; inline-size: {{ $gap['width'] }}%"><bdi aria-hidden="true">{{ trans_choice('forumwright::dossier.years', $gap['years'], ['count' => $gap['years']]) }}</bdi><span class="sr-only">{{ trans_choice('forumwright::dossier.years_empty', $gap['years'], ['count' => $gap['years']]) }}</span></span>@endforeach
                                </div>
                            </div>
                        </div>
                        <p class="mt-2 flex gap-4 text-xs font-semibold text-fw-muted">
                            <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-sm bg-fw-accent"></span>{{ __('forumwright::dossier.work') }}</span>
                            <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-sm bg-[#8b5cf6]"></span>{{ __('forumwright::dossier.school') }}</span>
                        </p>
                    @endif

                    <ol class="mt-5 grid gap-0">
                        @foreach ($tl['list'] as $e)
                            @php $edu = $e->kind === 'education'; @endphp
                            <li class="relative flex gap-4 border-fw-line pb-5 last:pb-0 [&:not(:last-child)]:border-b [&:not(:first-child)]:pt-5">
                                <span class="grid size-11 shrink-0 place-items-center rounded-xl {{ $edu ? 'bg-[color-mix(in_srgb,#8b5cf6_16%,transparent)] text-[#7c3aed] dark:text-[#c4b5fd]' : 'bg-fw-accent-soft text-fw-accent' }}">{!! $svg($edu ? 'education' : 'work', 20) !!}</span>
                                <div class="min-w-0">
                                    <p class="font-bold text-fw-text">{{ $e->title }}</p>
                                    @if ($e->org || $e->location)<p class="text-fw-text">{{ $e->org }}@if ($e->org && $e->location) · @endif<span class="text-fw-muted">{{ $e->location }}</span></p>@endif
                                    @if (($when = implode(' · ', array_filter([Dossiers::dates($e), Dossiers::duration($e)]))) !== '')
                                        <p class="mt-0.5 text-sm text-fw-muted">{{ $when }}</p>
                                    @endif
                                    @if ($e->description)<p class="mt-2 whitespace-pre-line break-words leading-relaxed text-fw-text">{{ $e->description }}</p>@endif
                                </div>
                            </li>
                        @endforeach
                    </ol>
                </div>
            @endif

            @if ($d['certificates'] !== null || $earned !== '')
                <div class="fw-card p-5 sm:p-6">
                    <h3 class="text-lg font-bold text-fw-text">{{ __('forumwright::dossier.certificates') }}</h3>
                    {!! $earned !!}
                    @if ($d['certificates'] !== null)
                    <ul class="mt-4 grid gap-3 sm:grid-cols-2">
                        @foreach ($d['certificates'] as $c)
                            <li class="flex min-w-0 gap-3 rounded-2xl border border-fw-line p-3">
                                @if ($c->image_path)
                                    <img src="{{ Storage::disk('public')->url($c->image_path) }}" alt="" width="64" height="48" loading="lazy" class="h-12 w-16 shrink-0 rounded-lg object-cover">
                                @else
                                    <span class="grid h-12 w-12 shrink-0 place-items-center rounded-xl bg-[color-mix(in_srgb,#f59e0b_18%,transparent)] text-[#b45309] dark:text-[#fcd34d]">{!! $svg('cert', 22) !!}</span>
                                @endif
                                <div class="min-w-0">
                                    <p class="font-bold leading-snug text-fw-text">{{ $c->title }}</p>
                                    <p class="text-sm text-fw-muted">{{ $c->org }}@if ($c->org && $c->starts_on) · @endif{{ Dossiers::dates($c) }}</p>
                                    @if ($c->url)<a href="{{ $c->url }}" rel="nofollow ugc noopener" target="_blank" class="text-sm font-semibold">{{ __('forumwright::dossier.verify') }} →</a>@endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                    @endif
                </div>
            @endif
        </div>
        @endif

        @if ($hasSide)
        <aside class="grid min-w-0 content-start gap-5">
            @if ($d['skills'] !== null)
                <div class="fw-card p-5">
                    <h3 class="text-lg font-bold text-fw-text">{{ __('forumwright::dossier.skills') }}</h3>
                    @php [$first, $rest] = Dossiers::folded($d['skills']); $all = array_sum(array_map(count(...), $d['skills'])); @endphp
                    @include('forumwright::profile.skills', ['groups' => $first])
                    @if ($rest !== [])
                        <details class="group mt-4">
                            <summary class="flex min-h-11 cursor-pointer list-none items-center gap-2 text-sm font-semibold text-fw-accent [&::-webkit-details-marker]:hidden">
                                <span class="group-open:hidden">{{ __('forumwright::dossier.skills_all', ['count' => $all]) }}</span><span class="hidden group-open:inline">{{ __('forumwright::dossier.skills_fewer') }}</span>
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="group-open:rotate-180"><path d="m6 9 6 6 6-6"/></svg>
                            </summary>
                            @include('forumwright::profile.skills', ['groups' => $rest, 'goesOn' => array_key_last($first)])
                        </details>
                    @endif
                </div>
            @endif

            @if ($d['languages'] !== null)
                <div class="fw-card p-5">
                    <h3 class="text-lg font-bold text-fw-text">{{ __('forumwright::dossier.languages') }}</h3>
                    <ul class="mt-3 grid gap-3">
                        @foreach ($d['languages'] as $l)
                            <li class="flex items-center justify-between gap-3">
                                <span class="font-semibold text-fw-text">{{ $l->title }}</span>
                                <span class="rounded-full border border-fw-line px-2.5 py-0.5 text-xs font-bold text-fw-text" title="{{ __('forumwright::dossier.cefr.'.($l->cefr ?: 'B1')) }}">{{ $l->cefr === 'native' ? __('forumwright::dossier.native') : $l->cefr }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if ($d['links'] !== null)
                <div class="fw-card p-5">
                    <h3 class="text-lg font-bold text-fw-text">{{ __('forumwright::dossier.links') }}</h3>
                    <ul class="mt-3 grid gap-1">
                        @foreach ($d['links'] as $l)
                            <li class="min-w-0"><a href="{{ $l->url }}" rel="nofollow ugc noopener me" target="_blank" class="flex min-w-0 items-center gap-3 rounded-xl px-2 py-2 font-semibold text-fw-text no-underline hover:bg-fw-bg">
                                <span class="grid size-8 shrink-0 place-items-center rounded-lg bg-fw-bg text-fw-muted">{!! $svg(Dossiers::linkKind($l->url)) !!}</span>
                                <span class="min-w-0 truncate">{{ $l->title !== '' ? $l->title : preg_replace('~^https?://(www\.)?~', '', rtrim((string) $l->url, '/')) }}</span>
                            </a></li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </aside>
        @endif
    </div>
</section>
@endif
