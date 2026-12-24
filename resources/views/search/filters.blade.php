{{-- What narrows the results. A plain form: it works without JavaScript, and on a phone it opens under the tabs. --}}
@php
    $shown = $tags->take(max(6, $picked->count()));
    $rest = $tags->slice($shown->count())->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE);
@endphp
<div class="min-w-0">
    @if ($on > 0)
        <ul class="mb-3 flex flex-wrap gap-2 lg:hidden" aria-label="{{ __('forumwright::search.filters') }}">
            @foreach ($picked as $t)<li><a class="fw-search-on" href="{{ $link(['tag' => $picked->where('id', '!=', $t->id)->pluck('slug')->all(), 'page' => null]) }}">{{ $t->name }}<span class="sr-only">, {{ __('forumwright::search.take_off') }}</span></a></li>@endforeach
            @if ($filters->group !== null)<li><a class="fw-search-on" href="{{ $link(['group' => null, 'page' => null]) }}">{{ $groupChoices->firstWhere('id', $filters->group)->name ?? __('forumwright::search.group') }}<span class="sr-only">, {{ __('forumwright::search.take_off') }}</span></a></li>@endif
            @if ($filters->by !== '')<li><a class="fw-search-on" href="{{ $link(['by' => null, 'page' => null]) }}"><bdi dir="ltr">{{ '@'.$filters->by }}</bdi><span class="sr-only">, {{ __('forumwright::search.take_off') }}</span></a></li>@endif
            @if ($filters->when !== null)<li><a class="fw-search-on" href="{{ $link(['when' => null, 'page' => null]) }}">{{ __('forumwright::search.when_'.$filters->when) }}<span class="sr-only">, {{ __('forumwright::search.take_off') }}</span></a></li>@endif
            @if ($filters->answered)<li><a class="fw-search-on" href="{{ $link(['answered' => null, 'page' => null]) }}">{{ __('forumwright::search.answered') }}<span class="sr-only">, {{ __('forumwright::search.take_off') }}</span></a></li>@endif
        </ul>
    @endif
    <details class="fw-search-filters fw-card group" data-fw-filters>
        <summary class="lg:group-open:hidden flex min-h-12 cursor-pointer list-none items-center gap-2 px-4 font-bold text-fw-text">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M7 12h10M10 17h4"/></svg>
            {{ __('forumwright::search.filters') }}@if ($on > 0)<span class="rounded-full bg-fw-accent-soft px-2 text-sm text-fw-accent">{{ $on }}</span>@endif
        </summary>
        <form method="GET" action="{{ route('forumwright.search') }}" class="grid gap-4 p-4 lg:p-5">
            <input type="hidden" name="q" value="{{ $q }}">
            @if ($type !== 'all')<input type="hidden" name="type" value="{{ $type }}">@endif
            @if ($sort !== 'best')<input type="hidden" name="sort" value="{{ $sort }}">@endif
            @if ($exact)<input type="hidden" name="exact" value="1">@endif
            <div class="flex min-h-11 items-center justify-between gap-3 {{ $on > 0 ? '' : 'max-lg:hidden' }}">
                <h2 class="max-lg:sr-only text-base font-bold text-fw-text">{{ __('forumwright::search.filters') }}</h2>
                @if ($on > 0)<a href="{{ $link($clear + ['page' => null]) }}" class="ms-auto inline-flex min-h-11 items-center rounded-xl border border-fw-line px-3 text-sm font-semibold text-fw-text no-underline">{{ __('forumwright::search.clear') }}</a>@endif
            </div>
            @if ($tags->isNotEmpty() && $type !== 'posts')
                <fieldset class="min-w-0">
                    <legend class="mb-1.5 text-sm font-bold text-fw-text">{{ __('forumwright::search.tags') }}</legend>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($shown as $t)<label class="fw-search-tag"><input type="checkbox" name="tag[]" value="{{ $t->slug }}" @checked(in_array($t->id, $filters->tags, true))><span aria-hidden="true" class="size-2 shrink-0 rounded-full" style="background: {{ $t->color }}"></span><span class="min-w-0 truncate">{{ $t->name }}</span></label>@endforeach
                    </div>
                    @if ($rest->isNotEmpty())
                        <details class="mt-1">
                            <summary class="inline-flex min-h-11 cursor-pointer items-center text-sm font-semibold text-fw-accent">{{ trans_choice('forumwright::search.more_tags', $rest->count(), ['count' => $rest->count()]) }}</summary>
                            <div class="flex max-h-64 flex-wrap gap-2 overflow-y-auto py-1">
                                @foreach ($rest as $t)<label class="fw-search-tag"><input type="checkbox" name="tag[]" value="{{ $t->slug }}"><span aria-hidden="true" class="size-2 shrink-0 rounded-full" style="background: {{ $t->color }}"></span><span class="min-w-0 truncate">{{ $t->name }}</span></label>@endforeach
                            </div>
                        </details>
                    @endif
                </fieldset>
            @endif
            @if ($allFilters && $groupChoices->isNotEmpty() && $type !== 'discussions')
                <div class="min-w-0">
                    <label for="sf-group" class="mb-1.5 block text-sm font-bold text-fw-text">{{ __('forumwright::search.group') }}</label>
                    <select id="sf-group" name="group" class="fw-input min-h-11"><option value="">{{ __('forumwright::search.any_group') }}</option>@foreach ($groupChoices as $g)<option value="{{ $g->id }}" @selected($g->id === $filters->group)>{{ $g->name }}</option>@endforeach</select>
                </div>
            @endif
            <div class="min-w-0">
                <label for="sf-by" class="mb-1.5 block text-sm font-bold text-fw-text">{{ __('forumwright::search.by') }}</label>
                <input id="sf-by" name="by" value="{{ $filters->by }}" class="fw-input min-h-11" placeholder="{{ __('forumwright::search.by_placeholder') }}" maxlength="60" autocomplete="off" autocapitalize="none" spellcheck="false" list="sf-people" @auth data-fw-people="{{ route('forumwright.mentions.suggest') }}" @endauth>
                <datalist id="sf-people"></datalist>
                @if ($filters->author === 0)<p class="fw-help">{{ __('forumwright::search.nobody', ['name' => $filters->by]) }}</p>@endif
            </div>
            <div class="min-w-0">
                <label for="sf-when" class="mb-1.5 block text-sm font-bold text-fw-text">{{ __('forumwright::search.when') }}</label>
                <select id="sf-when" name="when" class="fw-input min-h-11"><option value="">{{ __('forumwright::search.when_any') }}</option>@foreach (array_keys(\Forumwright\Search\Filters::WHEN) as $w)<option value="{{ $w }}" @selected($w === $filters->when)>{{ __('forumwright::search.when_'.$w) }}</option>@endforeach</select>
            </div>
            @if ($allFilters)
                <label class="flex min-h-11 cursor-pointer items-center gap-3 text-[15px] font-semibold text-fw-text"><input type="checkbox" name="answered" value="1" class="size-5 shrink-0 accent-fw-accent" @checked($filters->answered)>{{ __('forumwright::search.only_answered') }}</label>
            @endif
            <button class="fw-btn fw-btn-primary min-h-11" data-fw-filter-go>{{ __('forumwright::search.show') }}</button>
        </form>
    </details>
    {{-- Beside the results on a computer: open before anything is painted. --}}
    <script>if (matchMedia('(min-width: 64rem)').matches) Object.assign(document.querySelector('[data-fw-filters]'), { open: true }).dataset.auto = '';</script>
</div>
