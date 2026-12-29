{{-- The bottom of every page: one line, or what the owner arranged under Admin → Appearance → Menu. There a heading with links is a column, and links of their own stand in the line at the bottom. The menu builder's picture brings one that isn't live. --}}
@php $foot = isset($tried) ? $tried['items'] : \Forumwright\Support\HeaderNav::foot(); @endphp
@if ($foot === null)
    <footer class="mx-auto {{ ($wide ?? false) ? 'max-w-7xl' : 'max-w-5xl' }} px-4 py-8 text-center text-sm fw-muted">
        <x-forumwright::slot name="layout.footer" />
        <div class="flex flex-wrap items-center justify-center gap-x-4">
            @foreach (\Forumwright\Support\HeaderNav::oneLine() as $item)
                <a href="{{ $item['url'] }}" class="inline-flex min-h-11 items-center text-fw-muted">{{ $item['label'] }}</a>
            @endforeach
            @include('forumwright::partials.powered-by')
        </div>
    </footer>
@else
    @php [$columns, $line] = collect($foot)->partition(fn (array $item): bool => isset($item['kids'])); @endphp
    {{-- Not inside: the footer sticks to the window's bottom, and a window an extension opens from in there would be under the chat button. --}}
    <div class="fw-foot-added px-4 text-center text-sm fw-muted"><x-forumwright::slot name="layout.footer" /></div>
    <footer class="fw-foot">
        <nav aria-label="{{ __('forumwright::ui.footer') }}">
            @if ($columns->isNotEmpty())
                <div class="fw-foot-columns">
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
            </div>
        </nav>
    </footer>
@endif
