<div class="rounded-[18px] bg-fw-surface p-3.5 shadow-[0_2px_10px_rgba(15,26,46,.06)] sm:px-4">
    @if (! $open)
        <div class="flex flex-wrap items-center gap-3">
            @include('forumwright::partials.avatar', ['user' => auth()->user(), 'size' => 40])
            <button type="button" wire:click="start('post')" class="min-h-11 min-w-0 flex-[1_1_14rem] rounded-full border-[1.5px] border-fw-line bg-fw-bg px-4 text-start text-fw-muted">{{ __('forumwright::groups.share_something', ['group' => \Forumwright\Models\Group::query()->whereKey($groupId)->value('name')]) }}</button>
            <span class="flex flex-wrap gap-1.5">
                <button type="button" wire:click="start('thread')" class="min-h-10 rounded-full bg-fw-accent-soft px-3.5 font-bold text-fw-text">{{ __('forumwright::groups.start_thread') }}</button>
                <button type="button" wire:click="start('question')" class="min-h-10 rounded-full bg-fw-bg px-3.5 font-semibold text-fw-text">{{ __('forumwright::groups.question') }}</button>
            </span>
        </div>
    @else
        <form wire:submit="submit" data-fw-posts novalidate>
<div aria-hidden="true" style="position:absolute;inset-inline-start:-10000px;inline-size:1px;block-size:1px;overflow:hidden"><label>Website<input type="text" wire:model="website" tabindex="-1" autocomplete="off"></label></div>
            <div class="mb-3 flex gap-1.5" role="tablist">
                @foreach (['post' => __('forumwright::groups.kind_post'), 'thread' => __('forumwright::groups.kind_thread')] as $k => $label)
                    <button type="button" role="tab" aria-selected="{{ $kind === $k ? 'true' : 'false' }}" wire:click="$set('kind', '{{ $k }}')" class="min-h-9 rounded-full px-3.5 text-sm font-bold {{ $kind === $k ? 'bg-fw-text text-fw-surface' : 'bg-fw-bg text-fw-muted' }}">{{ $label }}</button>
                @endforeach
            </div>
            @if ($kind === 'thread')
                <label for="pc-title" class="sr-only">{{ __('forumwright::groups.thread_title') }}</label>
                <input id="pc-title" type="text" wire:model="title" maxlength="160" placeholder="{{ __('forumwright::groups.thread_title') }}" class="fw-input mb-2 text-lg font-semibold">
                @error('title')<p class="fw-error" role="alert">{{ $message }}</p>@enderror
            @endif
            <label for="pc-body" class="sr-only">{{ __('forumwright::groups.write_post') }}</label>
            <div wire:ignore>
            @include('forumwright::partials.editor-open')
            <textarea id="pc-body" @if (app(\Forumwright\Members\FirstLooks::class)->open(auth()->user(), \Forumwright\Members\FirstLooks::EDITOR)) data-look-first @endif @include('forumwright::partials.editor-attrs') @include('forumwright::partials.editor-embeds') wire:model="body" rows="{{ $kind === 'thread' ? 6 : 3 }}" maxlength="{{ \Forumwright\Groups\Posting::MAX_BODY }}" placeholder="{{ __('forumwright::groups.write_post') }}" class="fw-input"></textarea>
            @include('forumwright::partials.editor-close', ['for' => 'pc-body'])
            </div>
            @error('body')<p class="fw-error" role="alert">{{ $message }}</p>@enderror
            @include('forumwright::partials.pictures-new', ['shows' => 3])
            @error('photos')<p class="fw-error" role="alert">{{ $message }}</p>@enderror
            @error('photos.*')<p class="fw-error" role="alert">{{ $message }}</p>@enderror
            @include('forumwright::polls.editor')
            <div class="mt-3 flex flex-wrap items-center gap-2">
                <label class="fw-btn fw-btn-quiet cursor-pointer !px-3">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="10" r="1.6"/><path d="M21 16l-5-5-8 8"/></svg>
                    <span>{{ __('forumwright::groups.add_photos') }}</span>
                    <input type="file" data-fw-pics-add wire:model="photos" multiple accept="image/jpeg,image/png,image/gif,image/webp" class="sr-only">
                </label>
                @include('forumwright::polls.button')
                <span wire:loading wire:target="photos" class="text-xs text-fw-muted">{{ __('forumwright::ui.uploading') }}</span>
                @if ($kind === 'thread')
                    <label for="pc-flair" class="sr-only">{{ __('forumwright::groups.flair') }}</label>
                    <select id="pc-flair" wire:model="flair" class="fw-input !w-auto !py-2 text-sm">
                        <option value="">{{ __('forumwright::groups.flair_none') }}</option>
                        @foreach ($flairs as $f)<option value="{{ $f }}">{{ __('forumwright::groups.flair_'.$f) }}</option>@endforeach
                    </select>
                @endif
                <span class="ms-auto flex gap-2">
                    <button type="button" wire:click="$set('open', false)" class="fw-btn fw-btn-quiet">{{ __('forumwright::groups.cancel') }}</button>
                    <button type="submit" class="fw-btn fw-btn-primary" wire:loading.attr="disabled" wire:target="submit,photos">{{ __('forumwright::groups.publish') }}</button>
                </span>
            </div>
        </form>
    @endif
</div>
