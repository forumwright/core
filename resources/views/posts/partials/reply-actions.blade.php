{{-- Under a reply: vote, reply, react, share, best answer, more. --}}
<div class="mt-1.5 flex flex-wrap items-center gap-1 text-sm" x-data="{ replying: false }">
    @if (! $hidden)
        @include('forumwright::partials.vote', ['type' => 'reply', 'id' => $reply->id, 'score' => $reply->score, 'voted' => $votedReplies[$reply->id] ?? false, 'compact' => true])
        @if ($canPost && ! $post->locked_at)
            {{-- Shown and focused within the tap itself: a moment later an iPhone keeps its keyboard down. --}}
            <button type="button" x-on:click="replying = ! replying; if (replying) { $refs.form.style.display = ''; $refs.box.focus() }" class="rounded-full px-2.5 py-1 font-semibold text-fw-muted hover:bg-fw-bg hover:text-fw-text">{{ __('forumwright::groups.reply') }}</button>
        @endif
        @include('forumwright::partials.react', ['subject' => $reply, 'compact' => true])
        @include('forumwright::partials.share')
        @if (($viewer && $post->user_id === $viewer->id) || $canModerate)
            <form method="POST" action="{{ $post->actUrl() }}">@csrf<input type="hidden" name="do" value="{{ $isBest ? 'unsolve' : 'solve' }}"><input type="hidden" name="reply" value="{{ $reply->id }}"><button class="rounded-full px-2.5 py-1 font-semibold {{ $isBest ? 'text-fw-ok' : 'text-fw-muted' }} hover:bg-fw-bg hover:text-fw-text">{{ $isBest ? __('forumwright::groups.unmark_best') : __('forumwright::groups.mark_best') }}</button></form>
        @endif
    @endif
    @if ($viewer)@include('forumwright::posts.partials.tools', ['reply' => $reply])@endif
    @if ($canPost && ! $post->locked_at && ! $hidden)
        <form x-ref="form" x-show="replying" x-cloak method="POST" data-fw-posts data-fw-reply-box="{{ $reply->id }}" action="{{ $post->replyUrl() }}" class="mt-2 w-full">
            @csrf
@include('forumwright::partials.bot-trap')<input type="hidden" name="parent_id" value="{{ $reply->id }}">
            <label class="sr-only" for="rb-{{ $reply->id }}">{{ __('forumwright::groups.replying_to', ['name' => $author?->display_name ?? '']) }}</label>
            @include('forumwright::partials.editor-open')
            <textarea id="rb-{{ $reply->id }}" x-ref="box" @include('forumwright::partials.editor-attrs') @include('forumwright::partials.editor-embeds') name="body" rows="2" maxlength="{{ \Forumwright\Groups\Posting::MAX_BODY }}" required placeholder="{{ __('forumwright::groups.replying_to', ['name' => $author?->display_name ?? '']) }}" class="fw-input">@if ($isChild && $author){{ '@'.$author->handle.' ' }}@endif</textarea>
            @include('forumwright::partials.editor-close', ['for' => 'rb-'.$reply->id])
            <div class="mt-2 flex gap-2"><button class="fw-btn fw-btn-primary !min-h-9">{{ __('forumwright::groups.post_reply') }}</button><button type="button" x-on:click="replying = false" class="fw-btn fw-btn-quiet !min-h-9">{{ __('forumwright::groups.cancel') }}</button></div>
        </form>
    @endif
</div>
