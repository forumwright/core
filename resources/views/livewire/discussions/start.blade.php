<div class="mx-auto max-w-3xl">
    <nav aria-label="Breadcrumb" class="mb-3 text-sm text-fw-muted"><a href="{{ route('forumwright.discussions') }}" class="no-underline"><bdi>{{ __('forumwright::discussions.discussions') }}</bdi></a> › <span class="font-bold text-fw-text"><bdi>{{ __('forumwright::discussions.start') }}</bdi></span></nav>
    @if ($asking !== [])<div class="mb-4">@include('forumwright::networks.ask', ['live' => true])</div>@endif
    <form wire:submit="submit" data-fw-posts class="rounded-[22px] bg-fw-surface p-4 shadow-[0_14px_36px_rgba(15,26,46,.12)] sm:p-6" novalidate>
<div aria-hidden="true" style="position:absolute;inset-inline-start:-10000px;inline-size:1px;block-size:1px;overflow:hidden"><label>Website<input type="text" wire:model="website" tabindex="-1" autocomplete="off"></label></div>
        <div class="flex items-center gap-3">
            @include('forumwright::partials.avatar', ['user' => $me, 'size' => 46])
            <div class="min-w-0">
                <h1 class="text-xl font-extrabold text-fw-text">{{ __('forumwright::discussions.start') }}</h1>
                <p class="text-sm text-fw-muted">{{ $primary ? __('forumwright::discussions.posted_in').' '.$primary->name : __('forumwright::discussions.pick_tag') }}</p>
            </div>
        </div>

        {{-- 1. Where: the main tag decides who sees it and who can reply. --}}
        <fieldset class="mt-5">
            <legend class="text-sm font-bold text-fw-text">{{ __('forumwright::discussions.main_tag') }}</legend>
            @if ($startable->isEmpty() && $visible->isEmpty())
                <div class="mt-2">@include('forumwright::discussions.partials.no-tags')</div>
            @endif
            <div class="mt-2 flex flex-wrap gap-2">
                @foreach ($startable as $t)
                    <button type="button" wire:click="pickTag({{ $t->id }})" aria-pressed="{{ $primaryTagId === $t->id ? 'true' : 'false' }}"
                        class="inline-flex min-h-10 items-center gap-2 rounded-full px-3.5 text-sm font-bold {{ $primaryTagId === $t->id ? 'bg-fw-text text-fw-surface' : 'bg-fw-bg text-fw-text hover:bg-fw-accent-soft' }}">
                        <span aria-hidden="true" class="size-2.5 rounded-full" style="background: {{ $t->color }}"></span><span>@include('forumwright::discussions.partials.inside', ['tags' => $visible])<bdi>{{ $t->name }}</bdi></span>
                    </button>
                @endforeach
                @foreach ($locked as $t)
                    <span class="inline-flex min-h-10 cursor-not-allowed items-center gap-2 rounded-full bg-fw-bg px-3.5 text-sm font-semibold text-fw-muted" title="{{ __('forumwright::discussions.staff_only') }}">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg><span>@include('forumwright::discussions.partials.inside', ['tags' => $visible])<bdi>{{ $t->name }}</bdi></span><span class="sr-only">({{ __('forumwright::discussions.staff_only') }})</span>
                    </span>
                @endforeach
            </div>
            @error('primaryTagId')<p class="fw-error" role="alert">{{ $message }}</p>@enderror
        </fieldset>

        @if ($primary && $startable->count() > 1)
            <fieldset class="mt-4">
                <legend class="text-sm font-bold text-fw-text">{{ __('forumwright::discussions.more_tags', ['max' => \Forumwright\Groups\Posting::MAX_TAGS - 1]) }}</legend>
                <div class="mt-2 flex flex-wrap gap-1.5">
                    @foreach ($startable->where('id', '!=', $primaryTagId) as $t)
                        @php $on = in_array($t->id, $moreTagIds, true); @endphp
                        <button type="button" wire:click="toggleMore({{ $t->id }})" aria-pressed="{{ $on ? 'true' : 'false' }}"
                            @disabled(! $on && count($moreTagIds) >= \Forumwright\Groups\Posting::MAX_TAGS - 1)
                            class="inline-flex min-h-9 items-center gap-1.5 rounded-full px-3 text-[13px] font-semibold disabled:opacity-50 {{ $on ? 'bg-fw-accent-soft text-fw-text ring-2 ring-fw-accent' : 'bg-fw-bg text-fw-text hover:bg-fw-accent-soft' }}">
                            <span aria-hidden="true" class="size-2 rounded-full" style="background: {{ $t->color }}"></span><span>@include('forumwright::discussions.partials.inside', ['tags' => $visible])<bdi>{{ $t->name }}</bdi></span>
                        </button>
                    @endforeach
                </div>
            </fieldset>
        @endif

        {{-- 2. The title, with a prefix in front of it. --}}
        @if ($prefixes->isNotEmpty())
            <div class="mt-5 flex flex-wrap items-center gap-1.5" role="group" aria-label="{{ __('forumwright::discussions.prefix') }}">
                <span class="me-1 text-sm font-bold text-fw-text">{{ __('forumwright::discussions.prefix') }}</span>
                @foreach ($prefixes as $p)
                    <button type="button" wire:click="pickPrefix({{ $p->id }})" aria-pressed="{{ $prefixId === $p->id ? 'true' : 'false' }}" class="rounded-full p-0.5 {{ $prefixId === $p->id ? 'ring-2 ring-fw-accent ring-offset-2 ring-offset-fw-surface' : 'opacity-80 hover:opacity-100' }}">
                        @include('forumwright::discussions.partials.prefix', ['prefix' => $p])
                    </button>
                @endforeach
            </div>
            @error('prefix')<p class="fw-error" role="alert">{{ $message }}</p>@enderror
        @endif
        <label for="sd-title" class="sr-only">{{ __('forumwright::groups.thread_title') }}</label>
        <input id="sd-title" type="text" wire:model="title" maxlength="160" placeholder="{{ __('forumwright::discussions.title_placeholder') }}" class="fw-input mt-3 text-lg font-bold">
        @error('title')<p class="fw-error" role="alert">{{ $message }}</p>@enderror

        {{-- 3. The words: the same editor as everywhere. --}}
        <label id="sd-body-label" for="sd-body" class="sr-only">{{ __('forumwright::groups.write_post') }}</label>
        <div wire:ignore class="mt-3">
            @include('forumwright::partials.editor-open')
            <textarea id="sd-body" @if (app(\Forumwright\Members\FirstLooks::class)->open(auth()->user(), \Forumwright\Members\FirstLooks::EDITOR)) data-look-first @endif @include('forumwright::partials.editor-attrs') @include('forumwright::partials.editor-embeds') @if ($body !== '') data-fw-editor-open @endif wire:model="body" rows="8" maxlength="{{ \Forumwright\Groups\Posting::MAX_BODY }}" placeholder="{{ __('forumwright::discussions.body_placeholder') }}" class="fw-input"></textarea>
            @include('forumwright::partials.editor-close', ['for' => 'sd-body'])
        </div>
        @error('body')<p class="fw-error" role="alert">{{ $message }}</p>@enderror

        @include('forumwright::partials.pictures-new', ['shows' => 2])
        @error('photos')<p class="fw-error" role="alert">{{ $message }}</p>@enderror
        @error('photos.*')<p class="fw-error" role="alert">{{ $message }}</p>@enderror

        @include('forumwright::polls.editor')

        @if ($goes !== [])<div class="mt-5">@include('forumwright::networks.goes', ['live' => true])</div>@endif

        <div class="mt-4 flex flex-wrap items-center gap-3">
            <label class="inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-full px-3 font-semibold text-fw-muted hover:bg-fw-bg hover:text-fw-text">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="3"/><circle cx="9" cy="10" r="1.6"/><path d="m21 16-5-5-7 8"/></svg>
                <span>{{ __('forumwright::groups.add_photos') }}</span>
                <input type="file" data-fw-pics-add wire:model="photos" multiple accept="image/jpeg,image/png,image/gif,image/webp" class="sr-only">
            </label>
            @include('forumwright::polls.button')
            <span wire:loading wire:target="photos" class="text-xs text-fw-muted">{{ __('forumwright::ui.uploading') }}</span>
            <span class="ms-auto flex items-center gap-2">
                <a href="{{ route('forumwright.discussions') }}" class="fw-btn fw-btn-ghost">{{ __('forumwright::ui.cancel') }}</a>
                <button type="submit" class="fw-btn fw-btn-primary" wire:loading.attr="disabled" wire:target="submit,photos">{{ __('forumwright::discussions.post') }}</button>
            </span>
        </div>
    </form>
</div>
