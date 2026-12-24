{{-- A discussion in the compact list: the classic forum row for people who like it dense. --}}
@php $author = $post->author; @endphp
@php
    $foldWord = app(\Forumwright\Members\Mutes::class)->wordIn(auth()->user(), $post->title, $post->body);
    $fold = $foldWord !== null ? __('forumwright::members.mute_folded_word', ['word' => $foldWord]) : null;
@endphp
@if ($fold)<li class="px-4 py-1"><details class="fw-fold fw-fold-reply"><summary class="fw-fold-summary"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 5 6 9H2v6h4l5 4zM22 9l-6 6M16 9l6 6"/></svg><span>{{ $fold }}</span><span class="fw-fold-show">{{ __('forumwright::members.mute_show') }}</span></summary><ul class="m-0 list-none p-0">@endif
<li class="flex min-w-0 items-center gap-3 px-4 py-3">
    @if ($author && $post->via)@include('forumwright::networks.styles')@include('forumwright::networks.avatar', ['user' => $author, 'size' => 36, 'via' => $post->via])@elseif ($author)@include('forumwright::partials.avatar', ['user' => $author, 'size' => 36])@endif
    <div class="min-w-0 flex-1">
        <p class="truncate font-bold">
            @if ($post->prefix)<span class="me-1.5 align-[2px]">@include('forumwright::discussions.partials.prefix', ['prefix' => $post->prefix])</span>@endif
            <a href="{{ $post->url() }}" class="text-fw-text no-underline transition-colors hover:text-fw-accent">{{ $post->title }}</a>
        </p>
        <p class="mt-0.5 truncate text-[13px] text-fw-muted">{{ \Forumwright\View\Names::open($author, $post->via, true) }}{{ $author?->display_name ?? __('forumwright::members.deleted_member') }}{{ \Forumwright\View\Names::beside($author, $post->via, true) }}@if ($post->via) {{ __('forumwright::networks.from', ['network' => \Forumwright\Networks\Networks::name($post->via)]) }}@endif · <time datetime="{{ $post->created_at?->toIso8601String() }}">{{ $post->created_at?->diffForHumans() }}</time>@foreach ($post->tags->take(2) as $t) · <span class="font-semibold text-fw-text">{{ $t->name }}</span>@endforeach</p>
    </div>
    @if ($post->solved_reply_id)<span class="hidden rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-bold text-emerald-900 sm:inline dark:bg-emerald-950/60 dark:text-emerald-100">{{ __('forumwright::groups.solved') }}</span>@endif
    <span class="w-16 shrink-0 text-end text-[13px] text-fw-muted"><strong class="text-fw-text">{{ number_format($post->replies_count) }}</strong> {{ __('forumwright::discussions.replies_short') }}</span>
    <span class="hidden w-24 shrink-0 text-end text-[13px] text-fw-muted sm:block">{{ ($post->last_reply_at ?? $post->created_at)?->diffForHumans(short: true) }}</span>
</li>
@if ($fold)</ul></details></li>@endif
