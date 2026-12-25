@php
    $author = $reply->author;
    $hidden = $reply->hidden_at !== null;
    $isChild = $reply->parent_id !== null;
    $isBest = $post->solved_reply_id === $reply->id;
    $mutes = app(\Forumwright\Members\Mutes::class);
    $foldWord = $mutes->wordIn(auth()->user(), null, $reply->body);
    $fold = $author && $mutes->has(auth()->user(), 'person', $author->id) ? __('forumwright::members.mute_folded_person', ['name' => $author->display_name])
        : ($foldWord !== null ? __('forumwright::members.mute_folded_word', ['word' => $foldWord]) : null);
    $isAi = isset($helper) && $reply->user_id === $helper['id'];
@endphp
<div id="r{{ $reply->id }}" data-fw-by="{{ $author?->display_name ?? __('forumwright::members.deleted_member') }}" @if ($author !== null && $author->id === auth()->id()) data-fw-own @endif class="{{ $fold ? '' : 'flex gap-3' }} scroll-mt-24 {{ $isAi ? 'is-ai ' : '' }}{{ $isChild ? 'pt-3' : 'py-4' }}" @unless ($isChild) data-fw-reply @endunless>
@if ($fold)<details class="fw-fold fw-fold-reply"><summary class="fw-fold-summary"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 5 6 9H2v6h4l5 4zM22 9l-6 6M16 9l6 6"/></svg><span>{{ $fold }}</span><span class="fw-fold-show">{{ __('forumwright::members.mute_show') }}</span></summary>@endif
@if ($fold)<div class="flex gap-3 pt-3">@endif
    @if ($isAi)<div class="min-w-0 flex-1">@include('forumwright::helper.reply')</div>
    @else
    @if ($author)@include($reply->via ? 'forumwright::networks.avatar' : 'forumwright::partials.avatar', ['user' => $author, 'size' => $isChild ? 30 : 38, 'via' => $reply->via])@endif
    <div class="min-w-0 flex-1">
        <p class="flex flex-wrap items-center gap-x-2 text-[15px]">
            @if ($reply->via && $author && ! $author->anonymized_at)<strong><a href="{{ $post->url() }}?person={{ $author->id }}#person" rel="nofollow" class="text-fw-text no-underline transition-colors hover:text-fw-accent">{{ $author->display_name }}</a></strong>@else{{ \Forumwright\View\Names::open($author) }}<strong class="text-fw-text">{{ $author?->display_name ?? __('forumwright::members.deleted_member') }}</strong>{{ \Forumwright\View\Names::beside($author) }}@endif
            @if ($reply->via)@include('forumwright::networks.from', ['via' => $reply->via])@endif
            @if ($author && in_array($author->id, $instructorIds ?? [], true))<span class="rounded-full bg-fw-accent-soft px-2 py-px text-[11px] font-extrabold tracking-wide text-fw-accent uppercase">{{ __('forumwright::courses.instructor') }}</span>@endif
            @if ($author && $author->id === $post->user_id)<span class="text-sm text-fw-muted">· {{ __('forumwright::groups.author') }}</span>@endif
            <a href="#r{{ $reply->id }}" class="text-sm text-fw-muted no-underline transition-colors hover:text-fw-accent"><time datetime="{{ $reply->created_at?->toIso8601String() }}">{{ $reply->created_at?->diffForHumans() }}</time></a>@if ($reply->edited_at && ! $hidden && ! $reply->editedThere())<span class="text-sm text-fw-muted" title="{{ \Forumwright\Members\Zones::reader($reply->edited_at)->toDayDateTimeString() }}">· {{ __('forumwright::groups.edited') }}</span>@endif
            @if ($reply->by_email && ! $hidden)@include('forumwright::posts.partials.by-email')@endif
            @if ($isBest)<span class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-bold text-emerald-900 dark:bg-emerald-950/60 dark:text-emerald-100">{{ __('forumwright::groups.best_answer') }}</span>@endif
        </p>
        @if ($reply->hidden_reason === \Forumwright\Moderation\ModQueue::HELD)
            <p class="mt-2 rounded-xl bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-100" role="status">{{ __('forumwright::moderation.held_notice') }}</p>
            <div class="fw-prose mt-1 leading-relaxed text-fw-text">{{ \Forumwright\Content\RichText::render($reply->body) }}</div>
        @elseif ($hidden)
            <p class="mt-1 italic text-fw-muted">{{ $reply->hidden_reason === 'deleted by author' ? __('forumwright::groups.deleted_by_author') : __('forumwright::groups.hidden_by_mod', ['reason' => $reply->hidden_reason]) }}</p>
            @if ($canModerate && $reply->body !== '')<div class="fw-prose mt-1 rounded-lg border border-dashed border-fw-line p-2 text-sm text-fw-muted">{{ \Forumwright\Content\RichText::render($reply->body) }}</div>@endif
        @elseif (request('edit') === 'r'.$reply->id && $viewer && (($canEditOwn && $reply->user_id === $viewer->id && ! $post->locked_at) || $canModerate))
            @include('forumwright::posts.partials.edit-form', ['reply' => $reply])
        @else
            <div class="fw-prose mt-1 leading-relaxed text-fw-text" data-fw-words="reply-{{ $reply->id }}">{{ \Forumwright\Content\RichText::render($reply->body) }}</div>
            @include('forumwright::links.card', ['body' => $reply->body])
            @if ($reply->editedThere())<p class="mt-1.5 text-sm text-fw-muted">{{ __('forumwright::networks.edited_there', ['when' => $reply->edited_at->diffForHumans()]) }}</p>
            @elseif ($rowSent = $outside['sent'][$reply->id] ?? [])<p class="mt-1.5 text-sm text-fw-muted">{{ $post->via !== null && $rowSent === [$post->via] ? __('forumwright::networks.sent_to_thread', ['network' => \Forumwright\Networks\Networks::name($post->via)]) : __('forumwright::networks.also_sent', ['networks' => \Forumwright\Networks\Networks::sentence($rowSent)]) }}</p>@endif
        @endif
        @if (isset($helper) && \Forumwright\Helper\Shown::unread($helper, $viewer, $reply))@include('forumwright::helper.unread')@endif
        @include('forumwright::posts.partials.reply-actions')
        @include('forumwright::posts.partials.reply-children')
    </div>
    @endif
@if ($fold)</div></details>@endif
</div>
