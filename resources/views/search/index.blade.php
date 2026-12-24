@extends('forumwright::layouts.app', ['title' => $q !== '' ? __('forumwright::search.title_for', ['q' => $q]) : __('forumwright::search.title'), 'noindex' => true])

@php
    use Forumwright\Search\Search;
    $picked = $tags->whereIn('id', $filters->tags);
    // What's on now, as the address says it; a link changes one thing and keeps the rest.
    $now = ['q' => $q, 'type' => $type === 'all' ? null : $type, 'sort' => $sort === 'best' ? null : $sort, 'exact' => $exact ? '1' : null,
        'tag' => $picked->pluck('slug')->all() ?: null, 'by' => $filters->by, 'when' => $filters->when, 'group' => $filters->group, 'answered' => $filters->answered ? '1' : null];
    $link = fn (array $over) => route('forumwright.search', array_filter(array_merge($now, $over), fn ($v) => $v !== null && $v !== '' && $v !== []));
    $clear = ['tag' => null, 'by' => null, 'when' => null, 'group' => null, 'answered' => null];
    $on = $filters->count();
    $total = $articles->count() + ($posts?->total() ?? 0) + ($type === 'people' || $type === 'all' ? $people->count() : 0) + ($type === 'groups' || $type === 'all' ? $groups->count() : 0);
@endphp

@section('content')
    <div class="fw-search mx-auto {{ $canFilter ? 'max-w-[67rem]' : 'max-w-3xl' }}">
        <div class="relative" data-fw-search-box>
        <form method="GET" action="{{ route('forumwright.search') }}" role="search" class="fw-card flex items-center gap-2 p-2 shadow-[0_14px_36px_rgba(15,26,46,.12)]">
            <svg class="ms-2 shrink-0 text-fw-muted" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
            <label for="search-q" class="sr-only">{{ __('forumwright::search.title') }}</label>
            <input id="search-q" type="search" name="q" value="{{ $q }}" placeholder="{{ __('forumwright::search.placeholder') }}" maxlength="120" autocomplete="off" autocorrect="off" autocapitalize="none" spellcheck="false" enterkeyhint="search" @if ($q === '') autofocus @endif
                   class="min-w-0 flex-1 border-0 bg-transparent px-1 py-2.5 text-lg text-fw-text outline-none placeholder:text-fw-muted">
            @foreach (\Illuminate\Support\Arr::except($now, ['q', 'exact', 'tag']) as $name => $value)@if ($value !== null && $value !== '')<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endif @endforeach
            @foreach ($picked as $t)<input type="hidden" name="tag[]" value="{{ $t->slug }}">@endforeach
            <button class="fw-btn fw-btn-primary min-h-11">{{ __('forumwright::search.button') }}</button>
        </form>
        <x-forumwright::slot name="search.box" />
        </div>

        @if ($q === '')
            <section class="mt-8 text-center">
                <p class="text-xl font-extrabold text-fw-text">{{ __('forumwright::search.start') }}</p>
                <p class="mx-auto mt-2 max-w-md text-fw-muted">{{ __('forumwright::search.start_help') }}</p>
            </section>
        @else
            <div class="mt-5 flex flex-wrap items-center gap-2">
                <nav aria-label="{{ __('forumwright::search.title') }}" class="-mx-4 flex min-w-0 flex-[1_1_auto] gap-1.5 overflow-x-auto px-4 pb-1 sm:mx-0 sm:px-0">
                    @foreach (Search::TYPES as $t)
                        <a href="{{ $link(['type' => $t === 'all' ? null : $t, 'page' => null]) }}" @if ($type === $t) aria-current="page" @endif
                           class="inline-flex min-h-11 shrink-0 items-center rounded-full px-4 text-sm font-bold no-underline {{ $type === $t ? 'bg-fw-text text-fw-surface' : 'bg-fw-surface text-fw-muted shadow-sm hover:text-fw-text' }}">{{ __('forumwright::search.tab_'.$t) }}</a>
                    @endforeach
                </nav>
                @if (in_array($type, ['all', 'discussions', 'posts'], true) && $posts !== null)
                    <span class="ms-auto inline-flex rounded-full bg-fw-surface p-1 shadow-sm" role="group" aria-label="{{ __('forumwright::search.sort_best') }} / {{ __('forumwright::search.sort_new') }}">
                        @foreach (['best', 'new'] as $s)
                            <a href="{{ $link(['sort' => $s === 'best' ? null : $s, 'page' => null]) }}" aria-pressed="{{ $sort === $s ? 'true' : 'false' }}" class="inline-flex min-h-11 items-center rounded-full px-3.5 text-sm font-bold no-underline {{ $sort === $s ? 'bg-fw-accent-soft text-fw-accent' : 'text-fw-muted' }}">{{ __('forumwright::search.sort_'.$s) }}</a>
                        @endforeach
                    </span>
                @endif
            </div>
            <div class="{{ $canFilter ? 'mt-4 grid items-start gap-5 lg:grid-cols-[17.5rem_minmax(0,1fr)]' : '' }}">
            @if ($canFilter)@include('forumwright::search.filters')@endif
            <div class="min-w-0">
            <p class="{{ $canFilter ? '' : 'mt-3' }} px-1 text-[15px] text-fw-muted" role="status">{{ trans_choice('forumwright::search.results', $total, ['count' => number_format($total).($more ? '+' : ''), 'q' => $corrected ?? $q]) }}@if ($corrected !== null) <a href="{{ $link(['exact' => '1', 'page' => null]) }}" class="inline-flex min-h-11 items-center font-semibold underline">{{ __('forumwright::search.instead', ['q' => $q]) }}</a>@endif</p>

            @if ($articles->isNotEmpty())
                <section class="mt-4" aria-labelledby="s-articles">
                    <div class="mb-2 flex items-center justify-between px-1"><h2 id="s-articles" class="text-xs font-bold uppercase tracking-[.08em] text-fw-muted">{{ \Forumwright\Support\HeaderNav::knowledgeName() }}</h2>@if ($articlesMore)<a href="{{ route('forumwright.kb', ['q' => $corrected ?? $q]) }}" class="inline-flex min-h-11 items-center text-sm font-semibold">{{ __('forumwright::search.see_all') }} →</a>@endif</div>
                    <ul class="fw-card divide-y divide-fw-line px-4 sm:px-5">
                        @foreach ($articles as $a)
                            <li><a href="{{ $a->url() }}" class="flex min-w-0 items-start gap-3.5 py-4 group text-fw-text no-underline">@include('forumwright::knowledge.partials.tile', ['section' => $sections[$a->section_id]])<span class="min-w-0">
                                <span class="fw-search-snippet block text-[17px] font-bold leading-snug transition-colors group-hover:text-fw-accent">{!! Search::snippet($a->title, $terms, 160) !!}</span>
                                <span class="fw-search-snippet mt-0.5 block text-[15px] text-fw-muted">{!! Search::snippet((string) ($a->summary !== null && \Illuminate\Support\Str::contains($a->title.' '.$a->summary, $terms, true) ? $a->summary : $a->words), $terms, 160) !!}</span>
                                <span class="mt-1 block text-[13px] font-semibold text-fw-muted">{{ $sections[$a->section_id]->name }}</span>
                            </span></a></li>
                        @endforeach
                    </ul>
                </section>
            @endif

            <x-forumwright::slot name="search.top" :viewer="$viewer" :q="$q" :terms="$terms" :type="$type" />

            @if ($people->isNotEmpty())
                <section class="{{ $articles->isEmpty() ? 'mt-4' : 'mt-5' }}" aria-labelledby="s-people">
                    <div class="mb-2 flex items-center justify-between px-1"><h2 id="s-people" class="text-xs font-bold uppercase tracking-[.08em] text-fw-muted">{{ __('forumwright::search.people') }}</h2>@if ($peopleMore)<a href="{{ $link(['type' => 'people']) }}" class="text-sm font-semibold">{{ __('forumwright::search.see_all') }} →</a>@endif</div>
                    <ul class="grid gap-2.5 sm:grid-cols-2">
                        @foreach ($people as $person)
                            <li class="min-w-0"><a href="{{ route('forumwright.profile', $person->handle) }}" class="fw-card flex min-w-0 items-center gap-3 p-3 no-underline hover:ring-2 hover:ring-fw-accent-soft">
                                @include('forumwright::partials.avatar', ['user' => $person, 'size' => 44])
                                <span class="min-w-0"><span class="block truncate font-bold text-fw-text">{{ $person->display_name }}</span><span class="block truncate text-sm text-fw-muted"><bdi dir="ltr">{{ '@'.$person->handle }}</bdi> · {{ trans_choice('forumwright::search.followers', $person->followers_count, ['count' => number_format($person->followers_count)]) }}</span></span>
                            </a></li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @if ($groups->isNotEmpty())
                <section class="mt-5" aria-labelledby="s-groups">
                    <div class="mb-2 flex items-center justify-between px-1"><h2 id="s-groups" class="text-xs font-bold uppercase tracking-[.08em] text-fw-muted">{{ __('forumwright::search.groups') }}</h2>@if ($groupsMore)<a href="{{ $link(['type' => 'groups']) }}" class="text-sm font-semibold">{{ __('forumwright::search.see_all') }} →</a>@endif</div>
                    <ul class="grid gap-2.5 sm:grid-cols-2">
                        @foreach ($groups as $g)
                            <li class="min-w-0"><a href="{{ $g->url() }}" class="fw-card flex min-w-0 items-center gap-3 p-3 no-underline hover:ring-2 hover:ring-fw-accent-soft">
                                @include('forumwright::groups.partials.icon', ['group' => $g, 'size' => 44])
                                <span class="min-w-0"><span class="block truncate font-bold text-fw-text">{{ $g->name }}</span><span class="block truncate text-sm text-fw-muted">{{ trans_choice('forumwright::search.members', $g->members_count, ['count' => number_format($g->members_count)]) }}@if ($g->tagline) · {{ $g->tagline }}@endif</span></span>
                            </a></li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @if ($posts !== null && $posts->isNotEmpty())
                <section class="mt-4" aria-label="{{ __('forumwright::search.tab_discussions') }}">
                    <ul class="grid gap-3">
                        @foreach ($posts as $post)
                            @php
                                $text = $snippets[$post->id] ?? (string) $post->search_text;
                                $inReply = $text !== (string) $post->search_text && $text !== (string) $post->title;
                            @endphp
                            <li class="fw-card min-w-0 p-4 sm:p-5">
                                <p class="flex flex-wrap items-center gap-x-2 gap-y-1.5 text-[13px] text-fw-muted">
                                    @if ($post->author)<span class="flex min-w-0 items-center gap-2.5">@include('forumwright::partials.avatar', ['user' => $post->author, 'size' => 36])<span class="min-w-0 truncate font-semibold text-fw-text">{{ $post->author->display_name }}</span></span>@endif
                                    @if ($post->group)<span>{{ __('forumwright::search.in_group', ['group' => $post->group->name]) }}</span>@else @foreach ($post->tags->take(2) as $tag)<span class="inline-flex items-center gap-1 font-semibold text-fw-text"><span aria-hidden="true" class="size-2 rounded-full" style="background: {{ $tag->color }}"></span>{{ $tag->name }}</span>@endforeach @endif
                                    <span>· <time datetime="{{ $post->created_at?->toIso8601String() }}">{{ $post->created_at?->diffForHumans() }}</time></span>
                                    @if ($post->solved_reply_id !== null)<span class="fw-search-answered rounded-full px-2.5 py-0.5 text-xs font-bold">{{ __('forumwright::search.answered') }}</span>@endif
                                    @if ($inReply)<span class="rounded-full bg-fw-accent-soft px-2.5 py-0.5 text-xs font-bold text-fw-accent">{{ __('forumwright::search.in_reply') }}</span>@endif
                                </p>
                                <h3 class="mt-2.5 text-lg font-bold leading-snug">
                                    @if ($post->prefix)<span class="me-1.5 align-[2px]">@include('forumwright::discussions.partials.prefix', ['prefix' => $post->prefix])</span>@endif
                                    <a href="{{ $post->url() }}" class="text-fw-text no-underline transition-colors hover:text-fw-accent">{!! Search::snippet((string) ($post->title ?: \Illuminate\Support\Str::limit((string) $post->search_text, 80)), $terms, 160) !!}</a>
                                </h3>
                                <p class="fw-search-snippet mt-1.5 text-[15px] leading-relaxed text-fw-muted">{!! Search::snippet($text, $terms) !!}</p>
                                <p class="mt-2 text-[13px] text-fw-muted">{{ trans_choice('forumwright::search.replies', $post->replies_count, ['count' => number_format($post->replies_count)]) }}</p>
                            </li>
                        @endforeach
                    </ul>
                    @if ($posts->hasPages())<div class="mt-4">{{ $posts->links() }}</div>@endif
                </section>
            @endif

            @if ($total === 0)
                <section class="fw-card mt-4 p-8 text-center">
                    <p class="text-xl font-extrabold text-fw-text">{{ trans_choice('forumwright::search.results', 0, ['q' => $q]) }}</p>
                    <p class="mx-auto mt-2 max-w-md text-fw-muted">{{ __($on > 0 ? 'forumwright::search.none_filtered' : 'forumwright::search.none_help') }}</p>
                    @if ($on > 0)<a href="{{ $link($clear + ['page' => null]) }}" class="fw-btn fw-btn-ghost mt-4 min-h-11">{{ __('forumwright::search.clear_filters') }}</a>@endif
                </section>
            @endif
            </div>
            </div>
        @endif
    </div>
@endsection
