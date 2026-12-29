{{-- A thread's replies: best answer, sort, live arrivals, the replies and the reply form. Shared by thread pages and course lessons. --}}
@php $hidden ??= $post->hidden_at !== null; $group ??= null; $isMember ??= true; $threadBase ??= $post->url(); $threadHash ??= ''; $outside ??= ['on' => [], 'sent' => [], 'from' => [], 'started' => null]; $from ??= ''; $goes ??= []; $asking ??= []; $helper ??= null; @endphp
{{-- Its first answer may slot in while this page is open. --}}
@if ($helper !== null || app(\Forumwright\Helper\Shown::class)->answers($post))@include('forumwright::helper.styles')@endif
@if ($outside['on'] !== [] || $outside['from'] !== [] || app(\Forumwright\Networks\Networks::class)->any())@include('forumwright::networks.styles')@endif
@if ($solved && ! $solved->hidden_at)
    <section id="best-answer" data-fw-by="{{ $solved->author?->display_name ?? __('forumwright::members.deleted_member') }}" data-fw-copy="r{{ $solved->id }}" aria-label="{{ __('forumwright::groups.best_answer') }}" class="scroll-mt-24 rounded-[18px] border-2 border-emerald-300 bg-emerald-50 p-4 dark:border-emerald-700 dark:bg-emerald-950/30">
        <p class="text-[13px] font-extrabold tracking-wide text-emerald-900 uppercase dark:text-emerald-200">{{ __('forumwright::groups.best_answer') }}</p>
        <div class="mt-2.5 flex gap-3">
            @if ($helper !== null && $solved->user_id === $helper['id'])@include('forumwright::helper.avatar', ['user' => $solved->author, 'size' => 38])@elseif ($solved->author)@include('forumwright::partials.avatar', ['user' => $solved->author, 'size' => 38])@endif
            <div class="min-w-0"><p class="font-bold text-fw-text">{{ \Forumwright\View\Names::open($solved->author, $solved->via, true) }}{{ $solved->author?->display_name ?? __('forumwright::members.deleted_member') }}{{ \Forumwright\View\Names::beside($solved->author, $solved->via, true) }} @if ($helper !== null && $solved->user_id === $helper['id'])@include('forumwright::helper.badge') @endif<span class="font-medium text-fw-muted">· {{ $solved->created_at?->diffForHumans() }}</span></p>
                <div class="fw-prose mt-1.5 line-clamp-6 leading-relaxed text-fw-text">{{ $helper !== null && $solved->user_id === $helper['id'] ? \Forumwright\Helper\Shown::body($solved->body, $solved->id, [], true) : \Forumwright\Content\RichText::render($solved->body) }}</div>
                <a href="#r{{ $solved->id }}" class="mt-1 inline-block font-semibold">{{ __('forumwright::groups.reply') }} →</a></div>
        </div>
    </section>
@endif

<div class="flex flex-wrap items-center gap-2">
    <h2 data-fw-reply-count data-zero="{{ trans_choice('forumwright::groups.replies', 0, ['count' => 0]) }}" data-one="{{ trans_choice('forumwright::groups.replies', 1, ['count' => '{n}']) }}" data-other="{{ trans_choice('forumwright::groups.replies', 2, ['count' => '{n}']) }}" data-count="{{ $post->replies_count }}" class="text-lg font-bold text-fw-text">{{ trans_choice('forumwright::groups.replies', $post->replies_count, ['count' => number_format($post->replies_count)]) }}</h2>
    <span class="ms-auto flex gap-1.5">
        @foreach (['best', 'oldest', 'newest'] as $s)
            <a href="{{ $threadBase.(($q = http_build_query(array_filter(['from' => $from, 'sort' => $s === 'best' ? '' : $s]))) === '' ? '' : '?'.$q).$threadHash }}" @if ($sort === $s) aria-current="true" @endif class="inline-flex min-h-[34px] items-center rounded-full px-3 text-sm font-bold no-underline {{ $sort === $s ? 'bg-fw-text text-fw-surface' : 'bg-fw-surface text-fw-muted hover:text-fw-text' }}">{{ __('forumwright::groups.sort_'.$s) }}</a>
        @endforeach
    </span>
</div>
@if ($outside['from'] !== [] || $from !== '')
    <nav class="fw-net-pills" aria-label="{{ __('forumwright::networks.filter') }}">
        @foreach (['' => __('forumwright::networks.all'), 'here' => __('forumwright::networks.members')] + collect($outside['from'])->mapWithKeys(fn ($n) => [$n => \Forumwright\Networks\Networks::name($n)])->all() as $rowFrom => $rowName)
            <a href="{{ $threadBase.(($q = http_build_query(array_filter(['from' => $rowFrom, 'sort' => $sort === 'best' ? '' : $sort]))) === '' ? '' : '?'.$q).$threadHash }}" rel="nofollow" @if ($from === $rowFrom) aria-current="true" @endif>{{ $rowName }}</a>
        @endforeach
    </nav>
@endif

@if (app(\Forumwright\Members\Mutes::class)->has(auth()->user(), 'thread', $post->id))
    <div class="fw-card flex flex-wrap items-center gap-3 p-3.5 text-sm text-fw-muted" role="status">
        <span class="min-w-0 flex-1">{{ __('forumwright::members.mute_thread_banner') }}</span>
        @include('forumwright::partials.mute-button', ['kind' => 'thread', 'value' => $post->id, 'label' => '', 'class' => 'fw-btn fw-btn-ghost !min-h-9'])
    </div>
@endif
@if (($helper['waiting'] ?? []) !== [])@include('forumwright::helper.waiting')@endif
{{-- New replies while reading: slotted in where the next one belongs (the end of the last page, or the start when sorted by newest);
     elsewhere the pill opens the newest. --}}
<div class="sticky top-2 z-20 flex justify-center" data-fw-live-thread data-post="{{ $post->id }}" data-private="{{ app(\Forumwright\Forum\PostAccess::class)->canView(null, $post) ? '0' : '1' }}" data-after="{{ $lastReplyId }}" data-at="{{ now()->getTimestamp() }}"
     data-next="{{ $from !== '' ? '' : ($sort === 'newest' ? ($top->onFirstPage() ? 'start' : '') : ($top->onLastPage() ? 'end' : '')) }}" data-url="{{ $threadBase.'?sort=newest'.$threadHash }}"
     data-one="{{ trans_choice('forumwright::ui.live_new_replies', 1, ['count' => '{n}']) }}" data-other="{{ trans_choice('forumwright::ui.live_new_replies', 2, ['count' => '{n}']) }}">
    <button type="button" hidden class="fw-live-pill" aria-live="polite"></button>
</div>

{{-- Always there (hidden while empty), so replies that arrive live have somewhere to go. --}}
<div class="contents">
    <section data-fw-replies @if ($top->isEmpty()) hidden @endif class="divide-y divide-fw-line rounded-[18px] bg-fw-surface px-4 shadow-[0_2px_10px_rgba(15,26,46,.06)] sm:px-[18px]">
        @foreach ($top as $reply)
            @include('forumwright::posts.partials.reply', ['reply' => $reply])
        @endforeach
    </section>
    @if ($from !== '' && $top->isEmpty())<p class="fw-status">{{ __('forumwright::networks.none_from') }}</p>@endif
    @if ($top->hasPages())
        <nav class="flex justify-between" aria-label="{{ __('forumwright::ui.pages') }}">
            @if ($top->previousPageUrl())<a href="{{ $top->previousPageUrl() }}" class="fw-btn fw-btn-ghost" rel="prev">{{ __('forumwright::ui.newer') }}</a>@else<span></span>@endif
            @if ($top->nextPageUrl())<a href="{{ $top->nextPageUrl() }}" class="fw-btn fw-btn-ghost" rel="next">{{ __('forumwright::ui.older') }}</a>@endif
        </nav>
    @endif
</div>

@if ($canPost && ! $post->locked_at && ! $hidden)
    @include('forumwright::networks.ask')
    @php $mine = old('do') !== 'edit'; @endphp {{-- a change that wasn't saved has a form of its own above, with its words and what's wrong --}}
    <form method="POST" data-fw-posts data-fw-reply-box="0" action="{{ $post->replyUrl() }}" class="rounded-[18px] bg-fw-surface p-3.5 shadow-[0_2px_10px_rgba(15,26,46,.06)]">
        @csrf
@include('forumwright::partials.bot-trap')
        <label for="reply-body" class="sr-only">{{ __('forumwright::groups.write_reply') }}</label>
        @include('forumwright::partials.quoted')
        @include('forumwright::partials.editor-open')
        <textarea id="reply-body" @if (app(\Forumwright\Members\FirstLooks::class)->open(auth()->user(), \Forumwright\Members\FirstLooks::EDITOR)) data-look-first @endif @include('forumwright::partials.editor-attrs') @include('forumwright::partials.editor-embeds') @if ($mine && old('body')) data-fw-editor-open @endif name="body" rows="4" maxlength="{{ \Forumwright\Groups\Posting::MAX_BODY }}" required placeholder="{{ __('forumwright::groups.write_reply') }}" class="fw-input">{{ $mine ? old('body') : '' }}</textarea>
        @include('forumwright::partials.editor-close', ['for' => 'reply-body'])
        @if ($mine) @error('body')<p class="fw-error" role="alert">{{ $message }}</p>@enderror @endif
        @if ($goes !== [])<div class="mt-3">@include('forumwright::networks.goes')</div>@endif
        <div class="mt-2.5 flex flex-wrap items-center justify-between gap-2">
            <span class="fw-keys-hint text-xs text-fw-muted">{{ __('forumwright::ui.editor_hint') }}</span>
            <button class="fw-btn fw-btn-primary">{{ __('forumwright::groups.post_reply') }}</button>
        </div>
    </form>
@elseif ($post->locked_at)
    <p class="fw-status">{{ __('forumwright::groups.locked') }}</p>
@elseif (! $viewer)
    <p class="fw-status"><a href="{{ route('login') }}" class="underline">{{ __('forumwright::groups.sign_in_to_reply') }}</a></p>
@elseif ($group && ! $isMember)
    <div class="fw-card flex flex-wrap items-center justify-between gap-3 p-4"><span class="text-fw-text">{{ __('forumwright::groups.join_to_reply', ['group' => $group->name]) }}</span><livewire:forumwright.join-group :group="$group" :key="'join-r-'.$group->id" /></div>
@endif
