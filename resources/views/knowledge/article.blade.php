@php
    $name = \Forumwright\Support\HeaderNav::knowledgeName();
    $trail = array_values(array_filter([$parent, $section]));
    $about = $text['summary'] ?: \Illuminate\Support\Str::limit(\Forumwright\Content\ArticleText::plain($text['body']), 160);
    $ask = route('forumwright.discussions.create', ['article' => $article->id]);
    // Put together here, not in the script below: there, Blade takes "@context" for one of its own directives.
    $steps = [[$name, route('forumwright.kb')], ...array_map(fn ($s) => [$s->name, $s->url()], $trail), [$text['title'], $article->url()]];
    $jsonLd = ['@context' => 'https://schema.org', '@graph' => [
        array_filter(['@type' => 'TechArticle', 'headline' => $text['title'], 'description' => $about, 'url' => $article->url(), 'mainEntityOfPage' => $article->url(), 'datePublished' => $article->published_at?->toAtomString(), 'dateModified' => $article->changed_at?->toAtomString(),
            'author' => $article->author && ! $article->author->anonymized_at ? ['@type' => 'Person', 'name' => $article->author->display_name] : null]),
        ['@type' => 'BreadcrumbList', 'itemListElement' => array_map(fn (int $i, array $x) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $x[0], 'item' => $x[1]], array_keys($steps), $steps)],
    ]];
@endphp
@extends('forumwright::layouts.app', ['title' => $text['title'] ?: __('forumwright::knowledge.untitled'), 'description' => $about, 'canonical' => $article->url(), 'ogType' => 'article', 'wide' => true, 'noindex' => ! $public || $preview])
@push('head')
    @vite('resources/css/article.css')
    @if ($public && ! $preview)
        <script type="application/ld+json">{!! json_encode($jsonLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
    @endif
@endpush

@section('content')
    @if ($preview || ! $reads || $article->attention)
        <div class="fw-kb-note mb-4 flex-wrap {{ $article->attention ? 'is-warning' : '' }}" role="status">
            @include('forumwright::knowledge.partials.icon', ['name' => $article->attention ? 'warn' : 'info', 'size' => 22])
            <p class="min-w-0 flex-[1_1_18rem]">{{ match (true) {
                $edits && $article->attention === 'erased' => __('forumwright::knowledge.attention_erased'),
                $edits && $article->attention === 'source' => __('forumwright::knowledge.attention_source'),
                default => __($article->isPublished() ? 'forumwright::knowledge.preview_changes' : 'forumwright::knowledge.preview_draft'),
            } }}</p>
            @if ($edits && $article->attention)
                <form method="POST" action="{{ route('forumwright.kb.confirm', $article->id) }}">@csrf<button type="submit" class="fw-btn fw-btn-ghost min-h-11 font-bold">{{ __('forumwright::knowledge.attention_'.$article->attention.'_ok') }}</button></form>
            @endif
            <a href="{{ route('forumwright.kb.edit', $article->id) }}" class="fw-btn fw-btn-primary min-h-11 font-bold no-underline">{{ __('forumwright::knowledge.edit') }}</a>
        </div>
    @endif
    @include('forumwright::knowledge.partials.crumbs')
    <div class="fw-kb-page mt-2" data-fw-kb-article="{{ $article->id }}">
        @if ($section && $beside->count() > 1)
            <nav aria-label="{{ $section->name }}" class="fw-kb-nav fw-card !rounded-[18px] px-2.5 py-3.5">
                <a href="{{ $section->url() }}" class="flex shrink-0 items-center gap-3 px-2 pt-1 pb-3 text-[17px] font-bold text-fw-text no-underline transition-colors hover:text-fw-accent">@include('forumwright::knowledge.partials.tile', ['small' => true]){{ $section->name }}</a>
                <ul data-fw-kb-list>@foreach ($beside as $a)<li><a href="{{ $a->url() }}" @if ($a->id === $article->id) aria-current="page" @endif class="flex min-h-11 items-center rounded-[11px] px-2.5 py-2 text-[14.5px] leading-snug font-semibold break-words no-underline {{ $a->id === $article->id ? 'bg-fw-accent-soft text-fw-accent' : 'text-fw-text hover:bg-fw-bg' }}">{{ $a->title }}</a></li>@endforeach</ul>
            </nav>
        @endif
        <article class="fw-kb-body fw-card fw-kb-lift min-w-0 !rounded-[18px] p-5 sm:px-9 sm:py-8">
            <div class="flex items-start gap-3"><h1 class="min-w-0 flex-1 text-[29px] leading-[1.16] font-extrabold tracking-tight break-words text-fw-text sm:text-4xl">{{ $text['title'] ?: __('forumwright::knowledge.untitled') }}</h1>
                @if ($edits)<a href="{{ route('forumwright.kb.edit', $article->id) }}" class="grid size-11 shrink-0 place-items-center rounded-full border border-fw-line text-fw-text hover:bg-fw-bg" aria-label="{{ __('forumwright::knowledge.edit') }}">@include('forumwright::knowledge.partials.icon', ['name' => 'edit', 'size' => 18])</a>@endif</div>
            <div class="mt-3.5 flex flex-wrap items-center gap-x-3 gap-y-2 text-[13.5px]">
                @if ($article->author)<span class="flex min-w-0 items-center gap-2.5">@include('forumwright::partials.avatar', ['user' => $article->author, 'size' => 32])<span class="min-w-0"><b class="text-fw-text">{{ $article->author->display_name }}</b>@if ($article->changed_at) <span class="text-fw-muted">· {{ __('forumwright::knowledge.updated', ['when' => \Forumwright\Models\KbArticle::ago($article->changed_at)]) }}</span>@endif</span></span>@endif
                @if ($checked)<span class="fw-kb-pill {{ $checked['now'] ? 'is-ok' : 'is-old' }}">@if ($checked['now'])@include('forumwright::knowledge.partials.icon', ['name' => 'ok', 'size' => 14])@endif{{ __($checked['now'] ? 'forumwright::knowledge.checked_on' : 'forumwright::knowledge.last_checked_on', ['version' => $checked['version']]) }}</span>@endif
                <x-forumwright::slot name="article.tools" :article="$article" />
            </div>
            @if (count($outline) > 2)
                <details class="fw-kb-toc-phone mt-4"><summary class="flex min-h-[50px] cursor-pointer items-center gap-3 px-4 font-bold text-fw-text">@include('forumwright::knowledge.partials.icon', ['name' => 'list', 'size' => 19])<span class="flex-1">{{ __('forumwright::knowledge.on_this_page') }}</span></summary>
                    <ol class="px-4 pb-2">@foreach ($outline as $h)<li><a href="#{{ $h['id'] }}" class="flex min-h-11 items-center text-fw-text">{{ $h['text'] }}</a></li>@endforeach</ol></details>
            @endif
            @if ($text['summary'])<p class="mt-4 text-[17px] leading-relaxed text-fw-text sm:text-[19px]">{{ $text['summary'] }}</p>@endif
            @if ($text['minutes'] || $text['needs'])<p class="mt-3.5 flex flex-wrap gap-2">@if ($text['minutes'])<span class="fw-kb-pill">@include('forumwright::knowledge.partials.icon', ['name' => 'clock', 'size' => 14]){{ trans_choice('forumwright::knowledge.minutes', $text['minutes'], ['count' => $text['minutes']]) }}</span>@endif @if ($text['needs'])<span class="fw-kb-pill">{{ __('forumwright::knowledge.you_need', ['what' => $text['needs']]) }}</span>@endif</p>@endif
            <div class="fw-prose fw-kb-text mt-5 text-fw-text" data-fw-kb-text data-copy="{{ __('forumwright::knowledge.copy') }}" data-copied="{{ __('forumwright::knowledge.copied') }}">{{ $body }}</div>

            @if ($step !== false && ! $preview)
                @php $after = $path['articles'][$step + 1] ?? null; @endphp
                <section class="fw-kb-path mt-6 flex flex-wrap items-center gap-3 rounded-[18px] px-5 py-4 text-white" data-fw-kb-tick="{{ $article->id }}" data-undo="{{ __('forumwright::knowledge.undo') }}" data-mark="{{ __('forumwright::knowledge.done') }}" data-ask="{{ __('forumwright::knowledge.path_ask') }}" data-said="{{ $after ? __('forumwright::knowledge.path_next') : __('forumwright::knowledge.path_last') }}">
                    <div class="min-w-0 flex-[1_1_190px]"><p class="text-xs font-bold tracking-[.09em] text-[#a9c0f5] uppercase">{{ __('forumwright::knowledge.path_step', ['n' => $step + 1, 'count' => $path['articles']->count()]) }}</p>
                        <p class="mt-0.5 text-[17px] font-bold"><span data-text role="status">{{ __('forumwright::knowledge.path_ask') }}</span>@if ($after) <a href="{{ $after->url() }}" data-after class="text-white underline">{{ $after->title }}</a>@endif</p></div>
                    <button type="button" hidden class="inline-flex min-h-11 items-center gap-2 rounded-full bg-[#4fd48a] px-5 font-bold text-[#06281a]">@include('forumwright::knowledge.partials.icon', ['name' => 'ok', 'size' => 18])<span>{{ __('forumwright::knowledge.done') }}</span></button>
                </section>
            @endif

            @if ($asks)
                <section id="helpful" class="fw-card mt-5 !rounded-[18px] p-5" data-fw-kb-helpful data-mine="{{ $mine === null ? '' : ($mine ? '1' : '0') }}">
                    <form method="POST" action="{{ route('forumwright.kb.helpful', $article->id) }}" data-ask class="flex flex-wrap items-center gap-3.5" @if ($mine !== null) hidden @endif>
                        @csrf
                        <h2 class="min-w-0 flex-[1_1_170px] text-lg font-bold text-fw-text">{{ __('forumwright::knowledge.helpful') }}</h2>
                        <div class="flex gap-3">@foreach (['1' => ['up', 'yes'], '0' => ['down', 'no']] as $v => [$icon, $word])<button type="submit" name="helpful" value="{{ $v }}" class="fw-kb-btn">@include('forumwright::knowledge.partials.icon', ['name' => $icon, 'size' => 19]){{ __('forumwright::knowledge.'.$word) }}</button>@endforeach</div>
                    </form>
                    <form method="POST" action="{{ route('forumwright.kb.helpful', $article->id) }}" data-why hidden>
                        @csrf<input type="hidden" name="helpful" value="0">
                        <label for="kb-why" class="mb-1.5 block font-bold text-fw-text">{{ __('forumwright::knowledge.why') }}</label>
                        <textarea id="kb-why" name="reason" rows="3" maxlength="1000" class="fw-input w-full" placeholder="{{ __('forumwright::knowledge.why_help') }}"></textarea>
                        <div class="mt-3 flex gap-3"><button type="submit" class="fw-btn fw-btn-primary min-h-11 font-bold">{{ __('forumwright::knowledge.send') }}</button><button type="button" data-skip class="fw-kb-btn">{{ __('forumwright::knowledge.skip') }}</button></div>
                    </form>
                    <div data-thanks class="flex flex-wrap items-center gap-3" @if ($mine === null) hidden @endif>
                        <span class="grid size-11 shrink-0 place-items-center rounded-[13px]" style="background: var(--fw-kb-ok-soft); color: var(--fw-kb-ok)">@include('forumwright::knowledge.partials.icon', ['name' => 'ok', 'size' => 22])</span>
                        <p class="min-w-0 flex-[1_1_12rem]" role="status"><b class="text-fw-text">{{ __('forumwright::knowledge.thanks') }}</b><br><span data-said class="text-[13.5px] text-fw-muted">{{ $mine === null ? '' : \Forumwright\Http\Controllers\KnowledgeController::said($article) }}</span></p>
                        <button type="button" data-again class="fw-kb-btn">{{ __('forumwright::knowledge.change') }}</button>
                    </div>
                </section>
            @endif
            <x-forumwright::slot name="article.after" :article="$article" />
            @if ($next->isNotEmpty())
                <h2 class="mt-7 text-[19px] font-bold text-fw-text">{{ __('forumwright::knowledge.read_next') }}</h2>
                <div class="mt-3 grid grid-cols-[repeat(auto-fit,minmax(min(230px,100%),1fr))] gap-3">@foreach ($next as $a)<a href="{{ $a->url() }}" class="fw-card flex items-center gap-3 !rounded-[18px] p-3.5 text-fw-text no-underline hover:bg-fw-bg">@include('forumwright::knowledge.partials.tile')<span class="min-w-0"><b class="block leading-snug break-words">{{ $a->title }}</b><span class="text-[13.5px] text-fw-muted">{{ $section->name }}</span></span></a>@endforeach</div>
            @endif
        </article>
        <aside class="fw-kb-side">
            @if (count($outline) > 1)
                <nav aria-label="{{ __('forumwright::knowledge.on_this_page') }}" data-fw-kb-toc class="fw-kb-toc"><p class="text-xs font-bold tracking-[.09em] text-fw-muted uppercase">{{ __('forumwright::knowledge.on_this_page') }}</p>
                    <ol class="mt-2">@foreach ($outline as $h)<li><a href="#{{ $h['id'] }}">{{ $h['text'] }}</a></li>@endforeach</ol></nav>
            @endif
            @if ($reads)<section class="fw-card !rounded-[18px] p-4"><b class="text-fw-text">{{ __('forumwright::knowledge.stuck') }}</b><p class="mt-0.5 mb-3 text-[13.5px] text-fw-muted">{{ __('forumwright::knowledge.stuck_help') }}</p><a href="{{ $ask }}" class="fw-kb-btn w-full justify-center no-underline">{{ __('forumwright::knowledge.ask_about') }}</a></section>@endif
        </aside>
    </div>
@endsection
