{{-- A discussion as a social card: who and when first, its tags, prefix and title, a taste of it, pictures, votes, who replied. --}}
@php
    $author = $post->author;
    $people = $repliedBy['people'] ?? collect();
    $others = max(0, ($repliedBy['count'] ?? 0) - 2);
    $names = $people->take(2)->map(fn ($u) => $u->firstName())->values();
    $repliedText = match (true) {
        $people->isEmpty() => null,
        $names->count() === 1 => __('forumwright::discussions.repliers_one', ['name' => $names[0]]),
        $others === 0 => __('forumwright::discussions.repliers_two', ['a' => $names[0], 'b' => $names[1]]),
        $others === 1 => __('forumwright::discussions.repliers_many_one', ['a' => $names[0], 'b' => $names[1]]),
        default => __('forumwright::discussions.repliers_many', ['a' => $names[0], 'b' => $names[1], 'count' => number_format($others)]),
    };
@endphp
@php
    $foldWord = app(\Forumwright\Members\Mutes::class)->wordIn(auth()->user(), $post->title, $post->body);
    $fold = $foldWord !== null ? __('forumwright::members.mute_folded_word', ['word' => $foldWord]) : null;
@endphp
@if ($fold)<details class="fw-fold"><summary class="fw-fold-summary"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 5 6 9H2v6h4l5 4zM22 9l-6 6M16 9l6 6"/></svg><span>{{ $fold }}</span><span class="fw-fold-show">{{ __('forumwright::members.mute_show') }}</span></summary>@endif
<article class="relative overflow-hidden rounded-[20px] bg-fw-surface p-4 shadow-[0_2px_10px_rgba(15,26,46,.06)] transition hover:-translate-y-0.5 hover:shadow-[0_16px_36px_rgba(15,26,46,.14)] motion-reduce:transition-none motion-reduce:hover:translate-y-0 sm:p-5">
    @if (! empty($liveCount))<div class="fw-live-bar" aria-hidden="true"></div>@include('forumwright::partials.activity.live-chip')@endif
    <div class="flex min-w-0 items-center gap-3">
        @if ($author && $post->via)@include('forumwright::networks.styles')@include('forumwright::networks.avatar', ['user' => $author, 'size' => 46, 'via' => $post->via])@elseif ($author)@include('forumwright::partials.avatar', ['user' => $author, 'size' => 46])@endif
        <div class="min-w-0 flex-1">
            <p class="truncate font-bold text-fw-text">@if ($author){{ \Forumwright\View\Names::open($author, $post->via) }}<a href="{{ route('forumwright.profile', $author->handle) }}" class="text-fw-text no-underline transition-colors hover:text-fw-accent">{{ $author->display_name }}</a>{{ \Forumwright\View\Names::beside($author, $post->via) }} <span class="font-medium text-fw-muted">@if ($post->via){{ __('forumwright::networks.from', ['network' => \Forumwright\Networks\Networks::name($post->via)]) }}@else<bdi dir="ltr">{{ '@'.$author->handle }}</bdi>@endif</span>@else{{ __('forumwright::members.deleted_member') }}@endif</p>
            <p class="mt-0.5 flex flex-wrap items-center gap-x-1.5 text-[13px] text-fw-muted">
                <time datetime="{{ $post->created_at?->toIso8601String() }}">{{ $post->created_at?->diffForHumans() }}</time>
                @if ($post->tags->isNotEmpty())
                    <span>· {{ __('forumwright::discussions.posted_in') }}</span>
                    @foreach ($post->tags->take(3) as $t)
                        <a href="{{ $t->url() }}" class="inline-flex items-center gap-1 font-semibold text-fw-text no-underline transition-colors hover:text-fw-accent"><span aria-hidden="true" class="size-2 rounded-full" style="background: {{ $t->color }}"></span>{{ $t->name }}</a>
                    @endforeach
                @endif
            </p>
        </div>
    </div>
    <h2 class="mt-3 text-[21px] font-extrabold leading-snug">
        <x-forumwright::slot name="discussion.card.badges" :post="$post" />
        @if ($post->has_poll)<span class="fw-poll-chip me-1.5 inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 align-[3px] text-xs font-extrabold tracking-wide"><svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.4" stroke-linecap="round" aria-hidden="true"><path d="M5 20V10M12 20V4M19 20v-7"/></svg>{{ __('forumwright::polls.label') }}</span>@endif
        @if ($post->prefix)<span class="me-1.5 align-[3px]">@include('forumwright::discussions.partials.prefix', ['prefix' => $post->prefix])</span>@endif
        <a href="{{ $post->url() }}" class="text-fw-text no-underline transition-colors hover:text-fw-accent">{{ $post->title }}</a>
    </h2>
    @php $excerpt = \Forumwright\Content\RichText::plain($post->body); @endphp
    @if ($excerpt !== '')<p class="mt-1.5 line-clamp-2 leading-relaxed text-fw-muted">{{ \Illuminate\Support\Str::limit($excerpt, 260) }}</p>@endif
    @if ($post->images->isNotEmpty())
        @php $moreImages = $post->images->count() - $post->picturesOnCard(); @endphp
        <a href="{{ $post->url() }}" class="mt-3 grid max-w-[38rem] gap-1.5 {{ $post->images->count() === 1 ? 'grid-cols-1' : 'grid-cols-[2fr_1fr]' }}" aria-label="{{ $post->title }}{{ $moreImages > 0 ? ' ('.trans_choice('forumwright::groups.pictures.more', $moreImages, ['count' => $moreImages]).')' : '' }}">
            @foreach ($post->images->take($post->picturesOnCard()) as $img)
                <span class="relative block overflow-hidden rounded-[14px] bg-fw-bg {{ $post->images->count() === 1 ? 'aspect-[16/9]' : 'aspect-[4/3]' }}">
                    <img src="{{ $post->imageUrl($img->id) }}" alt="" width="{{ $img->width }}" height="{{ $img->height }}" loading="lazy" decoding="async" class="size-full object-cover">
                    @if ($loop->last && $moreImages > 0)<span class="fw-pic-more" aria-hidden="true" dir="ltr">+{{ $moreImages }}</span>@endif
                </span>
            @endforeach
        </a>
    @else{{ app(\Forumwright\Embeds\Embeds::class)->first($post->body, $post) }}
    @endif
    @if (($post->fed_reach ?? 0) > 0)<div class="mt-3.5">@include('forumwright::partials.reach')</div>@endif
    <div class="mt-3.5 flex flex-wrap items-center gap-2.5">
        @include('forumwright::partials.vote', ['type' => 'post', 'id' => $post->id, 'score' => $post->score, 'voted' => $voted, 'compact' => true])
        @include('forumwright::partials.reacted')
        <a href="{{ $post->url() }}" class="inline-flex min-h-9 items-center gap-2 rounded-full px-1.5 text-sm text-fw-muted no-underline hover:text-fw-text">
            @if ($people->isNotEmpty())
                <span aria-hidden="true" class="flex -space-x-1.5 rtl:space-x-reverse">@foreach ($people as $u)<span class="flex rounded-full ring-2 ring-fw-surface">@include('forumwright::partials.avatar', ['user' => $u, 'size' => 26])</span>@endforeach</span>
                <span>{{ $repliedText }}</span>
            @else
                <span>{{ trans_choice('forumwright::groups.replies', $post->replies_count, ['count' => number_format($post->replies_count)]) }}</span>
            @endif
        </a>
        @include('forumwright::partials.share')
        <span class="ms-auto flex flex-wrap items-center gap-1.5">
            @if ($post->pinned_at)<span class="rounded-full bg-fw-accent-soft px-2.5 py-0.5 text-xs font-bold text-fw-text">{{ __('forumwright::groups.pinned') }}</span>@endif
            @if ($post->solved_reply_id && ! $post->prefix?->marks_solved)<span class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-bold text-emerald-900 dark:bg-emerald-950/60 dark:text-emerald-100">{{ __('forumwright::groups.solved') }}</span>@endif
            @if ($post->locked_at)<span class="rounded-full bg-fw-bg px-2.5 py-0.5 text-xs font-bold text-fw-text">{{ __('forumwright::groups.locked_badge') }}</span>@endif
            @if ($post->replies_count > 0 && $post->last_reply_at)<span class="text-[13px] text-fw-muted">{{ __('forumwright::groups.last_reply', ['time' => $post->last_reply_at->diffForHumans()]) }}</span>@endif
        </span>
    </div>
</article>
@if ($fold)</details>@endif
