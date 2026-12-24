{{-- A discussion's tags while editing it: one main tag, and up to three more. Works without JavaScript; tag-picker.js keeps the two in step. --}}
@if (($mainNow === null || $tagChoices->has($mainNow->id)) && ($tagChoices->count() > 1 || $errors->has('tags')))
    @php
        $morePicked = array_map(intval(...), array_filter((array) old('tags', $post->tags->modelKeys()), is_scalar(...)));
        $access = app(\Forumwright\Forum\TagAccess::class);
        $canMove = $posting->mayMove($post, $canModerate);
        $closed = $mainNow !== null && ! $access->canView(null, $mainNow);
    @endphp
    <details class="fw-tag-picker" data-fw-tag-picker data-max="{{ \Forumwright\Groups\Posting::MAX_TAGS - 1 }}" @if ($errors->has('tags')) open @endif>
        <summary><span class="font-semibold">{{ __('forumwright::discussions.tags') }}<span class="sr-only">: </span></span>
            <span class="flex min-w-0 flex-wrap items-center gap-1.5" data-fw-tags-now>@foreach ($tagChoices->only($post->tags->modelKeys())->sortByDesc(fn ($t) => $t->id === $mainNow?->id) as $t)<span class="fw-tag-now"><i style="background: {{ $t->color }}"></i><bdi>{{ $t->name }}</bdi><span class="sr-only">, </span></span>@endforeach</span>
            <span class="fw-tag-change">{{ __('forumwright::discussions.change_tags') }}</span></summary>
        <input type="hidden" name="tag_was" value="{{ old('tag_was', $mainNow?->id) }}">
        <fieldset>
            <legend>{{ __('forumwright::discussions.main_tag') }}</legend>
            <p class="fw-tag-help">{{ __('forumwright::discussions.main_tag_help') }}</p>
            @if (! $canMove)<p class="fw-tag-help">{{ __('forumwright::discussions.cannot_move') }}</p>@endif
            @if ($closed && $canMove)<p class="mt-2 rounded-xl bg-amber-50 px-3 py-2 text-[13px] text-amber-900 dark:bg-amber-950/40 dark:text-amber-100">{{ __('forumwright::discussions.opens_up', ['tag' => $mainNow->name]) }}</p>@endif
            <div class="fw-tag-list">
                @foreach ($tagChoices as $t)
                    @continue($t->id !== $mainNow?->id && (! $canMove || ! $access->canStart($viewer, $t)))
                    <label class="fw-tag-pick"><input type="radio" name="tag" value="{{ $t->id }}" class="sr-only" @checked($mainPicked === $t->id)><i style="background: {{ $t->color }}"></i><span>@include('forumwright::discussions.partials.inside', ['tags' => $tagChoices])<bdi>{{ $t->name }}</bdi></span></label>
                @endforeach
            </div>
        </fieldset>
        <fieldset>
            <legend>{{ __('forumwright::discussions.more_tags', ['max' => \Forumwright\Groups\Posting::MAX_TAGS - 1]) }}</legend>
            <div class="fw-tag-list">
                @foreach ($tagChoices as $t)
                    <label class="fw-tag-pick" @if ($mainPicked === $t->id) hidden @endif><input type="checkbox" name="tags[]" value="{{ $t->id }}" class="sr-only" @checked($mainPicked !== $t->id && in_array($t->id, $morePicked, true))><i style="background: {{ $t->color }}"></i><span>@include('forumwright::discussions.partials.inside', ['tags' => $tagChoices])<bdi>{{ $t->name }}</bdi></span></label>
                @endforeach
            </div>
        </fieldset>
    </details>
    @error('tags')<p class="fw-error" role="alert">{{ $message }}</p>@enderror
@endif
