{{-- Editing a post or reply in place (?edit=p or ?edit=r12): the same editor as replying, the current text in it. --}}
@php $isReply = isset($reply); $subject = $isReply ? $reply : $post; $fid = $isReply ? 'edit-r'.$reply->id : 'edit-p'; @endphp
<form method="POST" data-fw-posts action="{{ $post->actUrl() }}" @unless ($isReply) enctype="multipart/form-data" @endunless class="fw-edit mt-3 grid gap-2.5">
    @csrf
    <input type="hidden" name="do" value="edit">
    @if ($isReply)<input type="hidden" name="reply" value="{{ $reply->id }}">@endif
    @if (! $isReply && $post->isDiscussion())
        <label class="grid gap-1"><span class="text-sm font-semibold text-fw-text">{{ __('forumwright::groups.title_label') }}</span>
            <input name="title" value="{{ old('title', $post->title) }}" required minlength="4" maxlength="160" class="fw-input font-bold">
        </label>
        @error('title')<p class="fw-error" role="alert">{{ $message }}</p>@enderror
        @php
            $currentPrefix = $post->prefix;
            $posting = app(\Forumwright\Groups\Posting::class);
            $tagChoices = auth()->user() ? $posting->tagChoices(auth()->user(), $post) : collect();
            $mainNow = $post->primaryTag();
            $mainPicked = (int) old('tag', $mainNow?->id);
            // Every prefix they could end up with, and the main tags each one goes with: tag-picker.js shows the right ones.
            $prefixes = auth()->user() ? $posting->prefixesUnder(auth()->user(), $tagChoices) : collect();
            $prefixTags = $prefixes->map(fn ($x) => $x['tags'])->all();
            $prefixChoices = $prefixes->map(fn ($x) => $x['prefix']);
            $pickedPrefix = (string) old('prefix', (string) ($post->prefix_id ?? ''));
        @endphp
        @include('forumwright::posts.partials.edit-tags')
        @if ($currentPrefix?->marks_solved)
            <p class="flex flex-wrap items-center gap-2 text-sm text-fw-muted">@include('forumwright::discussions.partials.prefix', ['prefix' => $currentPrefix]) {{ __('forumwright::discussions.prefix_solved_auto') }}</p>
        @elseif ($prefixChoices->isNotEmpty())
            <fieldset class="flex flex-wrap items-center gap-1.5" data-fw-prefixes @if (collect($prefixTags)->doesntContain(fn ($ids) => in_array($mainPicked, $ids, true))) hidden @endif>
                <legend class="sr-only">{{ __('forumwright::discussions.prefix') }}</legend>
                <span class="me-1 text-sm font-semibold text-fw-text" aria-hidden="true">{{ __('forumwright::discussions.prefix') }}</span>
                <label class="fw-prefix-pick">
                    <input type="radio" name="prefix" value="" class="sr-only" @checked($pickedPrefix === '')>
                    <span class="fw-prefix-none">{{ __('forumwright::discussions.no_prefix') }}</span>
                </label>
                @foreach ($prefixChoices as $p)
                    <label class="fw-prefix-pick" data-fw-under="{{ implode(' ', $prefixTags[$p->id]) }}" @if (! in_array($mainPicked, $prefixTags[$p->id], true)) hidden @endif>
                        <input type="radio" name="prefix" value="{{ $p->id }}" class="sr-only" @checked($pickedPrefix === (string) $p->id)>
                        @include('forumwright::discussions.partials.prefix', ['prefix' => $p])
                    </label>
                @endforeach
            </fieldset>
            @error('prefix')<p class="fw-error" role="alert">{{ $message }}</p>@enderror
        @endif
    @endif
    <label for="{{ $fid }}" class="sr-only">{{ __('forumwright::groups.edit') }}</label>
    @include('forumwright::partials.editor-open')
    <textarea id="{{ $fid }}" @include('forumwright::partials.editor-attrs') @include('forumwright::partials.editor-embeds') data-fw-editor-open name="body" rows="5" maxlength="{{ \Forumwright\Groups\Posting::room($subject) }}" @if (! ($subject instanceof \Forumwright\Models\Post && $post->images->isNotEmpty())) required @endif class="fw-input">{{ old('body', $subject->body) }}</textarea>
    @include('forumwright::partials.editor-close', ['for' => $fid])
    @error('body')<p class="fw-error" role="alert">{{ $message }}</p>@enderror
    @unless ($isReply)@include('forumwright::posts.partials.edit-pictures')@endunless
    <div class="flex flex-wrap items-center justify-end gap-2">
        <a href="{{ $post->url().($isReply ? '#r'.$reply->id : '') }}" class="fw-btn fw-btn-quiet no-underline">{{ __('forumwright::ui.dialog_cancel') }}</a>
        <button class="fw-btn fw-btn-primary">{{ __('forumwright::groups.save_edit') }}</button>
    </div>
</form>
