@php
    $author = $post->author;
    // Every link preview on the page in one query.
    app(\Forumwright\Links\LinkPreviews::class)->prime(collect([$post->body])->merge(collect($top ?? [])->pluck('body'))->merge(collect($children ?? [])->flatten()->pluck('body')));
    $headline = $post->title ?: \Illuminate\Support\Str::limit(\Forumwright\Content\RichText::plain($post->body), 80);
    $hidden = $post->hidden_at !== null;
    // Where it lives: its group, or (a discussion) its main tag.
    $placeName = $group ? $group->name : ($tag?->name ?? __('forumwright::discussions.discussions'));
    $placeUrl = $group ? $group->url() : ($tag ? $tag->url() : route('forumwright.discussions'));
    $private = ! $isPublic; // a guest can't open it
    // schema.org DiscussionForumPosting: what Google reads for its "Discussions and forums" results.
    $jsonLd = $private || $hidden ? null : [
        '@context' => 'https://schema.org',
        '@type' => 'DiscussionForumPosting',
        'headline' => $headline,
        'text' => \Illuminate\Support\Str::limit(\Forumwright\Content\RichText::plain($post->body), 5000),
        'url' => $post->url(),
        'datePublished' => $post->created_at?->toIso8601String(),
        'dateModified' => ($post->edited_at ?? $post->created_at)?->toIso8601String(),
        'author' => ['@type' => 'Person', 'name' => $author?->display_name ?? 'Deleted member', 'url' => $author ? route('forumwright.profile', $author->handle) : null],
        'isPartOf' => ['@type' => 'WebPage', 'name' => $placeName, 'url' => $placeUrl],
        'interactionStatistic' => [
            ['@type' => 'InteractionCounter', 'interactionType' => 'https://schema.org/LikeAction', 'userInteractionCount' => $post->score],
            ['@type' => 'InteractionCounter', 'interactionType' => 'https://schema.org/CommentAction', 'userInteractionCount' => $post->replies_count],
        ],
        'comment' => $top->getCollection()->filter(fn ($r) => ! $r->hidden_at)->take(20)->map(fn ($r) => [
            '@type' => 'Comment',
            'text' => \Illuminate\Support\Str::limit(\Forumwright\Content\RichText::plain($r->body), 2000),
            'datePublished' => $r->created_at?->toIso8601String(),
            'author' => ['@type' => $helper !== null && $r->user_id === $helper['id'] ? 'Organization' : 'Person', 'name' => $r->author?->display_name ?? 'Deleted member'],
            'upvoteCount' => $r->score,
        ] + ($helper !== null && $r->user_id === $helper['id'] ? ['digitalSourceType' => 'https://schema.org/TrainedAlgorithmicMediaDigitalSource'] : []))->values()->all(),
    ];
@endphp
@extends('forumwright::layouts.app', [
    'title' => $headline.' · '.$placeName,
    'description' => \Illuminate\Support\Str::limit(\Forumwright\Content\RichText::plain((string) $post->body), 160),
    'canonical' => $post->url(),
    'noindex' => $private || $hidden,
    'ogType' => 'article',
    'wide' => true,
])

@push('head')
    @if ($jsonLd)<script type="application/ld+json">{!! json_encode($jsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>@endif
@endpush

@section('content')
    <div class="mx-auto flex max-w-6xl flex-wrap items-start gap-5">
        <div class="flex min-w-0 flex-[999_1_36rem] flex-col gap-3.5">
            <nav aria-label="Breadcrumb" class="text-sm text-fw-muted">
                @if ($group)
                    <a href="{{ route('forumwright.groups') }}" class="no-underline"><bdi>{{ __('forumwright::groups.groups') }}</bdi></a> › <a href="{{ $placeUrl }}" class="font-bold no-underline"><bdi>{{ $placeName }}</bdi></a>
                @else
                    <a href="{{ route('forumwright.discussions') }}" class="no-underline"><bdi>{{ __('forumwright::discussions.discussions') }}</bdi></a>@if ($tag) › @foreach ($above as $t)<a href="{{ $t->url() }}" class="no-underline"><bdi>{{ $t->name }}</bdi></a> › @endforeach<a href="{{ $placeUrl }}" class="font-bold no-underline"><bdi>{{ $placeName }}</bdi></a>@endif
                @endif
            </nav>

            @if ($helper['needs'] ?? null)@include('forumwright::helper.styles')@include('forumwright::helper.needs')@endif
            @if ($canModerate)<div data-fw-waits role="status" class="empty:-mb-3.5">{!! trim(view('forumwright::posts.partials.waiting', ['waits' => $waits, 'post' => $post])->render()) !!}</div>@endif
            <article id="post" data-fw-by="{{ $author?->display_name ?? __('forumwright::members.deleted_member') }}" class="scroll-mt-24 rounded-[20px] bg-fw-surface shadow-[0_10px_30px_rgba(15,26,46,.08)] {{ $hidden ? 'opacity-80' : '' }}">
                @if ($outside['started'])@include('forumwright::networks.styles')<div class="overflow-clip rounded-t-[20px]">@include('forumwright::networks.started')</div>@endif
                <div class="p-5 sm:p-6">
                <p class="flex flex-wrap gap-2">
                    @if ($post->prefix)@include('forumwright::discussions.partials.prefix', ['prefix' => $post->prefix])@endif
                    @if ($post->flair)<span class="rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-bold text-amber-900 dark:bg-amber-950/60 dark:text-amber-100">{{ __('forumwright::groups.flair_'.$post->flair) }}</span>@endif
                    @if ($post->solved_reply_id && ! $post->prefix?->marks_solved)<span class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-bold text-emerald-900 dark:bg-emerald-950/60 dark:text-emerald-100">{{ __('forumwright::groups.solved') }}</span>@endif
                    @if ($post->pinned_at)<span class="rounded-full bg-fw-accent-soft px-2.5 py-0.5 text-xs font-bold text-fw-text">{{ __('forumwright::groups.pinned') }}</span>@endif
                    @if ($post->locked_at)<span class="rounded-full bg-fw-bg px-2.5 py-0.5 text-xs font-bold text-fw-text">{{ __('forumwright::groups.locked_badge') }}</span>@endif
                </p>
                @if ($post->isThread())<h1 class="mt-2.5 break-words text-2xl font-extrabold leading-tight text-fw-text sm:text-[28px]">{{ $post->title }}</h1>@endif
                @if (! $group && $tags->isNotEmpty())
                    <p class="mt-2 flex flex-wrap gap-1.5">@foreach ($tags as $t)@include('forumwright::discussions.partials.tag-chip', ['tag' => $t])@endforeach</p>
                @endif
                <div class="mt-3.5 flex items-center gap-2.5">
                    @if ($author)@include($post->via ? 'forumwright::networks.avatar' : 'forumwright::partials.avatar', ['user' => $author, 'size' => 42, 'via' => $post->via])@endif
                    <div class="min-w-0">
                        <p class="font-bold text-fw-text">@if ($author && $post->via)<a href="{{ $post->url() }}?person={{ $author->id }}#person" rel="nofollow" class="text-fw-text no-underline transition-colors hover:text-fw-accent">{{ $author->display_name }}</a> @include('forumwright::networks.from', ['via' => $post->via])@elseif ($author){{ \Forumwright\View\Names::open($author) }}<a href="{{ route('forumwright.profile', $author->handle) }}" class="text-fw-text no-underline transition-colors hover:text-fw-accent">{{ $author->display_name }}</a>{{ \Forumwright\View\Names::beside($author) }} <span class="font-medium text-fw-muted"><bdi dir="ltr">{{ '@'.$author->handle }}</bdi></span>@else{{ __('forumwright::members.deleted_member') }}@endif</p>
                        <p class="text-[13px] text-fw-muted"><time datetime="{{ $post->created_at?->toIso8601String() }}">{{ $post->created_at?->diffForHumans() }}</time>@if ($post->editedThere()) · {{ __('forumwright::networks.edited_there', ['when' => $post->edited_at->diffForHumans()]) }}@elseif ($post->edited_at) · {{ __('forumwright::groups.edited') }}@endif@if ($post->by_email && ! $hidden) @include('forumwright::posts.partials.by-email')@endif</p>
                    </div>
                </div>
                @if ($post->hidden_reason === \Forumwright\Moderation\ModQueue::HELD)
                    <p class="mt-4 rounded-xl bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-100" role="status">{{ __('forumwright::moderation.held_notice') }}</p>
                @elseif ($hidden)
                    <p class="mt-4 rounded-xl bg-red-50 p-3 text-red-900 dark:bg-red-950/40 dark:text-red-100">{{ $post->hidden_reason === 'deleted by author' ? __('forumwright::groups.deleted_by_author') : __('forumwright::groups.hidden_by_mod', ['reason' => $post->hidden_reason]) }}</p>
                @endif
                @if (request('edit') === 'p' && $viewer && (($canEditOwn && $post->user_id === $viewer->id && ! $hidden && ! $post->locked_at) || $canModerate))
                    @include('forumwright::posts.partials.edit-form')
                @elseif (! $hidden || $canModerate || ($post->hidden_reason === \Forumwright\Moderation\ModQueue::HELD && $viewer?->id === $post->user_id))
                    <div class="fw-prose mt-3.5 text-[17px] leading-relaxed text-fw-text" data-fw-words="post-{{ $post->id }}">{{ \Forumwright\Content\RichText::render($post->body) }}</div>
                    @if ($post->has_poll && ($poll = \Forumwright\Models\Poll::query()->with(['options', 'post'])->where('post_id', $post->id)->first()))@include('forumwright::polls.card', ['poll' => $poll])@endif
                    @include('forumwright::links.card', ['body' => $post->body])
                    @if ($post->images->isNotEmpty())
                        <div class="mt-4 grid gap-2 {{ $post->images->count() === 1 ? 'grid-cols-1' : 'grid-cols-2' }}">
                            @foreach ($post->images as $img)
                                <a href="{{ $post->imageUrl($img->id) }}" target="_blank" rel="noopener" data-fw-photo class="block overflow-hidden rounded-2xl bg-fw-bg">
                                    <img src="{{ $post->imageUrl($img->id) }}" alt="{{ __('forumwright::messages.picture_from', ['name' => $author?->display_name ?? '']) }}" width="{{ $img->width }}" height="{{ $img->height }}" loading="lazy" class="h-auto w-full">
                                </a>
                            @endforeach
                        </div>
                    @endif
                @endif
                @if ($helper !== null && \Forumwright\Helper\Shown::unread($helper, $viewer, $post))@include('forumwright::helper.unread')@endif
                @if (($post->fed_reach ?? 0) > 0)<div class="mt-4">@include('forumwright::partials.reach')</div>@endif
                @unless ($hidden)<div class="mt-4">@include('forumwright::partials.react', ['subject' => $post, 'compact' => false])</div>@endunless
                <div class="mt-3 flex flex-wrap items-center gap-2">
                    @include('forumwright::partials.vote', ['type' => 'post', 'id' => $post->id, 'score' => $post->score, 'voted' => $votedPost, 'compact' => false])
                    <span data-fw-reply-count data-zero="{{ trans_choice('forumwright::groups.replies', 0, ['count' => 0]) }}" data-one="{{ trans_choice('forumwright::groups.replies', 1, ['count' => '{n}']) }}" data-other="{{ trans_choice('forumwright::groups.replies', 2, ['count' => '{n}']) }}" data-count="{{ $post->replies_count }}" class="text-sm font-semibold text-fw-muted">{{ trans_choice('forumwright::groups.replies', $post->replies_count, ['count' => number_format($post->replies_count)]) }}</span>
                    @unless ($hidden)@include('forumwright::partials.share')@endunless
                    <span class="ms-auto">@if ($viewer)@include('forumwright::posts.partials.tools')@endif</span>
                </div>
                </div>
            </article>

            @include('forumwright::networks.also', ['row' => true])

            {{-- Extensions and Pro: above the replies (a thread's decision, live readers, what you missed). --}}
            <x-forumwright::slot name="thread.top" :post="$post" :viewer="$viewer" :moderate="$canModerate" :replies="$top" />

            @include('forumwright::posts.partials.thread-replies')
        </div>

        <aside class="flex min-w-0 flex-[1_1_17rem] flex-col gap-3.5 lg:max-w-[21rem]">
            @if ($helper['card'] ?? null)@include('forumwright::helper.card')@endif
            <section class="fw-card p-4">
                <h2 class="mb-2.5 font-bold text-fw-text">{{ __('forumwright::groups.in_this_thread') }}</h2>
                <dl class="grid grid-cols-[max-content_minmax(0,1fr)] gap-x-3.5 gap-y-2 text-sm">
                    <dt class="text-fw-muted">{{ __('forumwright::groups.replies_label') }}</dt><dd class="font-bold text-fw-text" data-fw-reply-count data-count="{{ $post->replies_count }}">{{ number_format($post->replies_count) }}</dd>
                    <dt class="text-fw-muted">{{ __('forumwright::groups.upvotes_label') }}</dt><dd class="font-bold text-fw-text">{{ number_format($post->score) }}</dd>
                </dl>
            </section>
            @include('forumwright::networks.also')
            @if ($someone)@include('forumwright::networks.person')@endif
            @if ($group)
                <a href="{{ $group->url() }}" class="fw-card flex items-center gap-3 p-4 no-underline">
                    @include('forumwright::groups.partials.icon', ['group' => $group, 'size' => 44, 'ring' => 0])
                    <span class="min-w-0"><span class="block truncate font-bold text-fw-text">{{ $group->name }}</span><span class="text-[13px] text-fw-muted">{{ trans_choice('forumwright::groups.members', $group->members_count, ['count' => number_format($group->members_count)]) }}</span></span>
                </a>
            @else
                @if ($tag)
                    <a href="{{ $tag->url() }}" class="fw-card flex items-center gap-3 p-4 no-underline">
                        @include('forumwright::discussions.partials.tag-dot', ['tag' => $tag, 'size' => 44])
                        <span class="min-w-0"><span class="block truncate font-bold text-fw-text">{{ $tag->name }}</span>@if ($tag->description)<span class="block truncate text-[13px] text-fw-muted">{{ $tag->description }}</span>@endif</span>
                    </a>
                @endif
                @if ($similar->isNotEmpty())
                    <section class="fw-card p-4">
                        <h2 class="mb-2 font-bold text-fw-text">{{ __('forumwright::discussions.similar') }}</h2>
                        <ul class="flex flex-col">
                            @foreach ($similar as $s)
                                <li><a href="{{ $s->url() }}" class="block rounded-xl p-2 text-fw-text no-underline hover:bg-fw-bg"><span class="line-clamp-2 font-semibold">{{ $s->title }}</span><span class="text-[13px] text-fw-muted">{{ trans_choice('forumwright::groups.replies', $s->replies_count, ['count' => number_format($s->replies_count)]) }}</span></a></li>
                            @endforeach
                        </ul>
                    </section>
                @endif
            @endif
        </aside>
    </div>
    @include('forumwright::partials.words-menu', ['subjects' => $shown])
@endsection
