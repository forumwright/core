{{-- The bottom of every page: one line, or what the owner arranged under Admin → Appearance → Menu. There a heading with links is a column, links of their own stand in the line at the bottom, and the logo, a few words and a last line can stand beside them. The menu builder's picture brings one that isn't live. --}}
@php
    $foot = isset($tried) ? $tried['items'] : \Forumwright\Support\HeaderNav::foot();
    // The logo, a few words and the last line. Around a page on an address of its own they stand also while the community is closed: whoever reads that page sees who runs it.
    $beside = isset($tried) ? $tried['beside'] : \Forumwright\Support\HeaderNav::besideFoot(open: ($abroad ?? null) !== null);
@endphp
{{-- On an address of its own a page shows nothing that extensions add to every page (it's kept, and the same for everybody). "own.footer" and "own.footer.line" are for them to say what has to stand there too: who runs the site, for example. --}}
@php
    // Around a page on an address of its own "Privacy" leads to that site's own privacy page, when its owner said it has one.
    $line = $foot === null ? \Forumwright\Support\HeaderNav::oneLine() : null;
    if ($foot === null && $beside !== []) {
        [$foot, $line] = [$line, null];
    }
    if (($privacyAt ?? null) !== null) {
        $here = route('forumwright.privacy');
        $lead = fn (array $items): array => array_map(fn (array $i): array => ['url' => ($i['url'] ?? null) === $here ? $privacyAt : ($i['url'] ?? null)] + (isset($i['kids']) ? ['kids' => array_map(fn (array $k): array => ['url' => ($k['url'] ?? null) === $here ? $privacyAt : ($k['url'] ?? null)] + $k, $i['kids'])] : []) + $i, $items);
        [$foot, $line] = [$foot === null ? null : $lead($foot), $line === null ? null : $lead($line)];
    }
@endphp
@if ($foot === null)
    <footer class="mx-auto {{ ($wide ?? false) ? 'max-w-7xl' : 'max-w-5xl' }} px-4 py-8 text-center text-sm fw-muted">
        @empty($abroad)<x-forumwright::slot name="layout.footer" />@else<x-forumwright::slot name="own.footer" />@endempty
        <div class="flex flex-wrap items-center justify-center gap-x-4">
            @foreach ($line as $item)
                <a href="{{ $item['url'] }}" class="inline-flex min-h-11 items-center text-fw-muted">{{ $item['label'] }}</a>
            @endforeach
            @include('forumwright::partials.powered-by')
            @isset($abroad)<x-forumwright::slot name="own.footer.line" />@endisset
        </div>
    </footer>
@else
    @php [$columns, $line] = collect($foot)->partition(fn (array $item): bool => isset($item['kids'])); @endphp
    {{-- Not inside: the footer sticks to the window's bottom, and a window an extension opens from in there would be under the chat button. --}}
    @empty($abroad)<div class="fw-foot-added px-4 text-center text-sm fw-muted"><x-forumwright::slot name="layout.footer" /></div>@endempty
    <footer class="fw-foot">
        <nav aria-label="{{ __('forumwright::ui.footer') }}">
            @if ($columns->isNotEmpty() || isset($beside['logo']) || isset($beside['words']))
                <div class="fw-foot-columns">
                    @if (isset($beside['logo']) || isset($beside['words']))
                        <div class="fw-foot-about">
                            @isset($beside['logo'])<a href="{{ ($abroad ?? null) === null ? route('forumwright.home') : $abroad.'/' }}" class="inline-flex min-h-11 max-w-full items-center text-fw-text no-underline">@include('forumwright::partials.logo')</a>@endisset
                            @foreach (explode("\n", $beside['words'] ?? '') as $words)
                                @if ($words !== '')<p>{{ \Forumwright\Menu\Words::linked($words) }}</p>@endif
                            @endforeach
                        </div>
                    @endif
                    @isset($abroad)<x-forumwright::slot name="own.footer" />@endisset
                    @foreach ($columns as $column)
                        <div>
                            <h2>{{ $column['label'] }}</h2>
                            <ul>
                                @foreach ($column['kids'] as $item)
                                    @if ($item['url'] !== null)<li>@include('forumwright::partials.menu.foot-link')</li>@endif
                                @endforeach
                            </ul>
                        </div>
                    @endforeach
                </div>
            @endif
            <div class="fw-foot-line">
                @foreach ($line as $item)
                    @include('forumwright::partials.menu.foot-link')
                @endforeach
                <div>@include('forumwright::partials.powered-by')</div>
                @isset($beside['last'])<p class="fw-foot-last">{{ \Forumwright\Menu\Words::linked($beside['last']) }}</p>@endisset
                @isset($abroad)@if ($columns->isEmpty())<x-forumwright::slot name="own.footer" />@endif<x-forumwright::slot name="own.footer.line" />@endisset
            </div>
        </nav>
    </footer>
@endif
