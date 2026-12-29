@php
    $author = $post->author;
    $flairs = ['question' => ['bg-amber-100 text-amber-900 dark:bg-amber-950/60 dark:text-amber-100', 'forumwright::groups.flair_question'], 'critique' => ['bg-violet-100 text-violet-900 dark:bg-violet-950/60 dark:text-violet-100', 'forumwright::groups.flair_critique'], 'discussion' => ['bg-sky-100 text-sky-900 dark:bg-sky-950/60 dark:text-sky-100', 'forumwright::groups.flair_discussion'], 'event' => ['bg-emerald-100 text-emerald-900 dark:bg-emerald-950/60 dark:text-emerald-100', 'forumwright::groups.flair_event']];
@endphp
@php
    $foldWord = app(\Forumwright\Members\Mutes::class)->wordIn(auth()->user(), $post->title, $post->body);
    $fold = $foldWord !== null ? __('forumwright::members.mute_folded_word', ['word' => $foldWord]) : null;
@endphp
@if ($fold)<details class="fw-fold"><summary class="fw-fold-summary"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 5 6 9H2v6h4l5 4zM22 9l-6 6M16 9l6 6"/></svg><span>{{ $fold }}</span><span class="fw-fold-show">{{ __('forumwright::members.mute_show') }}</span></summary>@endif
<article class="relative flex gap-3.5 overflow-hidden rounded-[18px] bg-fw-surface p-4 shadow-[0_2px_10px_rgba(15,26,46,.06)] transition hover:shadow-[0_6px_22px_rgba(15,26,46,.10)] sm:p-[18px] {{ $post->hidden_at ? 'opacity-70' : '' }}">
    <div class="flex w-11 shrink-0 flex-col items-center">
        @include('forumwright::partials.vote', ['type' => 'post', 'id' => $post->id, 'score' => $post->score, 'voted' => $voted, 'compact' => false])
    </div>
    @if (! empty($liveCount))<div class="fw-live-bar" aria-hidden="true"></div>@endif
    <div class="min-w-0 flex-1">
        @if (! empty($liveCount))@include('forumwright::partials.activity.live-chip')@endif
        <p class="flex flex-wrap items-center gap-x-2.5 gap-y-1.5 text-[13px] text-fw-muted">
            @if ($showGroup ?? false)
                <a href="{{ $group->url() }}" class="inline-flex min-w-0 items-center gap-1.5 font-bold text-fw-text no-underline transition-colors hover:text-fw-accent">@include('forumwright::groups.partials.icon', ['group' => $group, 'size' => 22, 'ring' => 0])<span class="truncate">{{ $group->name }}</span></a>
                <span aria-hidden="true" class="hidden sm:inline">·</span>
            @endif
            @if ($author)
                {{ \Forumwright\View\Names::open($author) }}<a href="{{ route('forumwright.profile', $author->handle) }}" class="inline-flex items-center gap-1.5 font-semibold text-fw-text no-underline transition-colors hover:text-fw-accent">@include('forumwright::partials.avatar', ['user' => $author, 'size' => 22]){{ $author->display_name }}</a>{{ \Forumwright\View\Names::beside($author) }}
            @else
                <span class="font-semibold">{{ __('forumwright::members.deleted_member') }}</span>
            @endif
            <time datetime="{{ $post->created_at?->toIso8601String() }}">{{ $post->created_at?->diffForHumans() }}</time>
            @if ($post->pinned_at)<span class="rounded-full bg-fw-accent-soft px-2 py-0.5 text-xs font-bold text-fw-text">{{ __('forumwright::groups.pinned') }}</span>@endif
            @if ($post->flair && isset($flairs[$post->flair]))<span class="rounded-full px-2 py-0.5 text-xs font-bold {{ $flairs[$post->flair][0] }}">{{ __($flairs[$post->flair][1]) }}</span>@endif
            @if ($post->has_poll)<span class="fw-poll-chip inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-extrabold"><svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.4" stroke-linecap="round" aria-hidden="true"><path d="M5 20V10M12 20V4M19 20v-7"/></svg>{{ __('forumwright::polls.label') }}</span>@endif
            @if ($post->solved_reply_id)<span class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-bold text-emerald-900 dark:bg-emerald-950/60 dark:text-emerald-100">{{ __('forumwright::groups.solved') }}</span>@endif
            @if ($post->locked_at)<span class="rounded-full bg-fw-bg px-2 py-0.5 text-xs font-bold text-fw-text">{{ __('forumwright::groups.locked_badge') }}</span>@endif
            @if ($post->hidden_at)<span class="rounded-full bg-red-100 px-2 py-0.5 text-xs font-bold text-red-900 dark:bg-red-950/60 dark:text-red-100">{{ __('forumwright::groups.hidden_badge') }}</span>@endif
        </p>
        @if ($post->isThread())
            <h2 class="mt-1.5 text-[19px] font-bold leading-snug"><a href="{{ $post->url() }}" class="text-fw-text no-underline transition-colors hover:text-fw-accent">{{ $post->title }}</a></h2>
            @if ($post->body !== '')<p class="mt-1 line-clamp-2 leading-relaxed text-fw-muted">{{ \Illuminate\Support\Str::limit(\Forumwright\Content\RichText::plain($post->body), 240) }}</p>@if ($post->images->isEmpty()){{ app(\Forumwright\Embeds\Embeds::class)->first($post->body, $post) }}@endif @endif
        @elseif ($post->body !== '')
            @php $plainBody = \Forumwright\Content\RichText::plain($post->body); @endphp
            @if (mb_strlen($plainBody) <= 600)
                <div class="fw-prose mt-1.5 leading-relaxed text-fw-text">{{ $post->images->isEmpty() ? app(\Forumwright\Embeds\Embeds::class)->body($post->body, feed: true, by: $post) : \Forumwright\Content\RichText::render($post->body) }}</div>
            @else
                <p class="mt-1.5 leading-relaxed text-fw-text">{{ \Illuminate\Support\Str::limit($plainBody, 600) }} <a href="{{ $post->url() }}" class="font-semibold">{{ __('forumwright::groups.read_more') }}</a></p>
            @endif
        @endif
        @if ($post->images->isNotEmpty())
            @php $moreImages = $post->images->count() - $post->picturesOnCard(); @endphp
            <div class="mt-2.5 grid max-w-[34rem] gap-1.5 {{ $post->images->count() === 1 ? 'grid-cols-1' : ($post->images->count() === 2 ? 'grid-cols-2' : 'grid-cols-3') }}">
                @foreach ($post->images->take($post->picturesOnCard()) as $img)
                    <a href="{{ $post->url() }}" class="relative block overflow-hidden rounded-xl bg-fw-bg {{ $post->images->count() === 1 ? 'aspect-[4/3]' : 'aspect-square' }}">
                        <img src="{{ $post->imageUrl($img->id) }}" alt="{{ __('forumwright::messages.picture_from', ['name' => $author?->display_name ?? '']) }}" width="{{ $img->width }}" height="{{ $img->height }}" loading="lazy" decoding="async" class="size-full object-cover">
                        @if ($loop->last && $moreImages > 0)<span class="fw-pic-more" aria-hidden="true" dir="ltr">+{{ $moreImages }}</span><span class="sr-only">{{ trans_choice('forumwright::groups.pictures.more', $moreImages, ['count' => $moreImages]) }}</span>@endif
                    </a>
                @endforeach
            </div>
        @endif
        @if (($post->fed_reach ?? 0) > 0)<div class="mt-3">@include('forumwright::partials.reach')</div>@endif
        <div class="mt-2.5 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm font-semibold text-fw-muted">
            <a href="{{ $post->url() }}" class="text-fw-muted no-underline hover:text-fw-text">{{ trans_choice($post->isThread() ? 'forumwright::groups.replies' : 'forumwright::groups.comments', $post->replies_count, ['count' => number_format($post->replies_count)]) }}</a>
            @if ($post->replies_count > 0 && $post->last_reply_at)<span>{{ __('forumwright::groups.last_reply', ['time' => $post->last_reply_at->diffForHumans()]) }}</span>@endif
            @unless ($post->hidden_at)@include('forumwright::partials.react', ['subject' => $post, 'compact' => true])@include('forumwright::partials.share')@endunless
        </div>
    </div>
</article>
@if ($fold)</details>@endif
