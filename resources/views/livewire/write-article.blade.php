@php
    $live = $article?->isPublished() ?? false;
    $icon = fn (string $name, int $size = 19) => view('forumwright::knowledge.partials.icon', compact('name', 'size'));
    $card = 'fw-card !rounded-[18px] p-5';
@endphp
<div x-data="{
        dirty: false, state: 'idle', timer: null, going: false,
        typed() { this.dirty = true; clearTimeout(this.timer); this.timer = setTimeout(() => this.now(), 2500); },
        async now() {
            clearTimeout(this.timer);
            if (! this.dirty || this.going || this.state === 'saving') return;
            this.dirty = false; this.state = 'saving';
            try { await this.$wire.autosave(); this.state = 'idle'; } catch { this.dirty = true; this.state = 'failed'; }
            if (this.dirty && this.state === 'idle') this.typed();
        },
        leaving() { this.dirty = false; clearTimeout(this.timer); },
    }" x-on:input="typed()" x-on:change="typed()" x-on:visibilitychange.document="document.hidden && now()" x-on:beforeunload.window="dirty && $event.preventDefault()">
    @assets @vite('resources/css/article.css') @endassets
    <div class="fw-kb-bar fw-kb-full sticky top-0 z-20 -mt-6 flex flex-wrap items-center gap-2 py-3 sm:gap-3">
        <a href="{{ $article && $live ? $article->url() : route('forumwright.kb') }}" class="grid size-11 shrink-0 place-items-center rounded-full border border-fw-line text-fw-text hover:bg-fw-bg" aria-label="{{ __('forumwright::knowledge.close') }}">{{ $icon('x') }}</a>
        <h1 class="text-[17px] font-bold text-fw-text max-sm:sr-only">{{ __($article ? 'forumwright::knowledge.edit_article' : 'forumwright::knowledge.new_article') }}</h1>
        <span class="fw-kb-pill {{ $live ? 'is-ok' : 'is-old' }}">{{ __($live ? 'forumwright::knowledge.live' : 'forumwright::knowledge.draft') }}</span>
        <p class="min-w-0 flex-1 text-[13.5px] text-fw-muted max-sm:order-last max-sm:basis-full max-sm:empty:hidden" role="status">
            <span x-show="state === 'saving'" x-cloak>{{ __('forumwright::knowledge.saving') }}</span>
            <span x-show="state === 'failed'" x-cloak class="font-semibold text-fw-danger">{{ __('forumwright::knowledge.save_failed') }}</span>
            <span x-show="state === 'idle'">@if ($savedAt){{ __($live ? 'forumwright::knowledge.changes_saved' : 'forumwright::knowledge.saved_now', ['when' => \Forumwright\Models\KbArticle::ago(\Illuminate\Support\Carbon::parse($savedAt))]) }}@elseif ($sectionId === null){{ __('forumwright::knowledge.saves_with_section') }}@endif</span>
        </p>
        <button type="button" wire:click="preview" data-fw-kb-first x-on:click="leaving()" class="fw-kb-btn">{{ __('forumwright::knowledge.preview') }}</button>
        <button type="button" wire:click="publish" x-on:click="leaving()" wire:loading.attr="disabled" wire:target="publish" class="fw-btn fw-btn-primary min-h-11 px-5 font-bold"><span class="sm:hidden">{{ __('forumwright::knowledge.publish') }}</span><span class="max-sm:hidden">{{ __($live ? 'forumwright::knowledge.publish_changes' : 'forumwright::knowledge.publish') }}</span></button>
    </div>

    <div class="mx-auto mt-6 flex max-w-[1164px] flex-wrap items-start gap-6">
        <div class="min-w-0 flex-[999_1_min(560px,100%)]">
            @if ($conflict !== null)
                <div class="fw-kb-note is-warning mb-4 flex-wrap" role="alert">
                    {{ $icon('warn', 22) }}<p class="min-w-0 flex-[1_1_16rem]"><b>{{ $conflict === '' ? __('forumwright::knowledge.conflict_you') : __('forumwright::knowledge.conflict', ['name' => $conflict]) }}</b> {{ __($conflict === '' ? 'forumwright::knowledge.conflict_help_you' : 'forumwright::knowledge.conflict_help') }}</p>
                    <a href="{{ route('forumwright.kb.edit', $articleId) }}" target="_blank" class="fw-kb-btn no-underline">{{ __($conflict === '' ? 'forumwright::knowledge.conflict_open_you' : 'forumwright::knowledge.conflict_open') }}</a>
                    <button type="button" wire:click="keepMine" class="fw-btn fw-btn-primary min-h-11 font-bold">{{ __('forumwright::knowledge.conflict_mine') }}</button>
                </div>
            @endif
            @if ($article?->attention)
                <div class="fw-kb-note is-warning mb-4 flex-wrap">
                    {{ $icon('warn', 22) }}<p class="min-w-0 flex-[1_1_16rem]">{{ __('forumwright::knowledge.attention_'.$article->attention) }}</p>
                    <button type="button" wire:click="confirm" class="fw-kb-btn">{{ __('forumwright::knowledge.attention_'.$article->attention.'_ok') }}</button>
                </div>
            @endif
            <section class="fw-card fw-kb-lift !rounded-[18px] p-4 sm:p-6">
                <div id="kb-tools" wire:ignore class="fw-kb-tools"></div>
                <label for="kb-title" class="sr-only">{{ __('forumwright::knowledge.title') }}</label>
                <textarea id="kb-title" wire:model="title" rows="1" maxlength="160" placeholder="{{ __('forumwright::knowledge.title') }}" x-on:keydown.enter.prevent class="fw-kb-title" @error('title') aria-invalid="true" aria-describedby="kb-title-e" @enderror></textarea>
                @error('title')<p id="kb-title-e" class="fw-error">{{ $message }}</p>@enderror
                @error('body')<p class="fw-error" role="alert">{{ $message }}</p>@enderror
                <label id="kb-body-label" for="kb-body" class="sr-only">{{ __('forumwright::knowledge.text') }}</label>
                <div wire:ignore class="fw-kb-editor mt-3">
                    @include('forumwright::partials.editor-open')
                    <textarea id="kb-body" @include('forumwright::partials.editor-attrs') @include('forumwright::partials.editor-embeds', ['page' => true]) @include('forumwright::partials.editor-article-attrs') data-toolbar="#kb-tools" data-toolbar-tip="{{ __('forumwright::knowledge.slash_tip') }}" data-fw-editor-open wire:model="body" rows="14" class="fw-input"></textarea>
                    @include('forumwright::partials.editor-close', ['for' => 'kb-body'])
                </div>
            </section>
        </div>
        <aside class="grid min-w-0 flex-[1_1_290px] gap-4">
            <section class="{{ $card }}">
                <h2 class="text-[17px] font-bold text-fw-text">{{ __('forumwright::knowledge.where') }}</h2>
                <label for="kb-section" class="mt-2 mb-1.5 block text-[14.5px] font-bold text-fw-text">{{ __('forumwright::knowledge.section') }}</label>
                <div class="flex items-center gap-2.5">
                    @if ($section)@include('forumwright::knowledge.partials.tile')@endif
                    <select id="kb-section" wire:model.live="sectionId" class="fw-input min-h-11 min-w-0 flex-1">
                        @if ($section === null)<option value="">{{ __('forumwright::knowledge.pick_section') }}</option>@endif
                        @foreach ($sections->whereNull('parent_id')->concat($sections->whereNotNull('parent_id')->reject(fn ($s) => $sections->has($s->parent_id))) as $s)
                            <option value="{{ $s->id }}">{{ $s->name }}</option>
                            @foreach ($sections->where('parent_id', $s->id) as $c)<option value="{{ $c->id }}">{{ $s->name }} › {{ $c->name }}</option>@endforeach
                        @endforeach
                    </select>
                </div>
                @error('section')<p class="fw-error">{{ $message }}</p>@enderror
                @if ($readers)<p class="mt-2.5 flex items-center gap-2 text-[13.5px] text-fw-muted">{{ $icon($readers === 'everyone' ? 'globe' : 'lock', 17) }}{{ __('forumwright::knowledge.readers_'.$readers) }}</p>@endif
                <label for="kb-summary" class="mt-3.5 mb-1.5 block text-[14.5px] font-bold text-fw-text">{{ __('forumwright::knowledge.summary') }}</label>
                <textarea id="kb-summary" wire:model="summary" rows="3" maxlength="300" class="fw-input w-full"></textarea>
                <div class="mt-3 grid grid-cols-[6.5rem_minmax(0,1fr)] gap-3">
                    <div><label for="kb-minutes" class="mb-1.5 block text-[14.5px] font-bold text-fw-text">{{ __('forumwright::knowledge.minutes_field') }}</label><input id="kb-minutes" type="number" inputmode="numeric" min="0" max="999" wire:model="minutes" class="fw-input min-h-11 w-full"></div>
                    <div class="min-w-0"><label for="kb-needs" class="mb-1.5 block text-[14.5px] font-bold text-fw-text">{{ __('forumwright::knowledge.needs_field') }}</label><input id="kb-needs" maxlength="160" wire:model="needs" placeholder="{{ __('forumwright::knowledge.needs_example') }}" class="fw-input min-h-11 w-full"></div>
                </div>
            </section>
            @if ($author)
                <section class="{{ $card }}">
                    <h2 class="text-[17px] font-bold text-fw-text">{{ __('forumwright::knowledge.credits') }}</h2>
                    <div class="mt-3 flex items-center gap-3">@include('forumwright::partials.avatar', ['user' => $author, 'size' => 40])<p class="min-w-0"><b class="block text-fw-text">{{ $author->display_name }}</b><span class="text-[13.5px] text-fw-muted">{{ __('forumwright::knowledge.looks_after') }}</span></p></div>
                </section>
            @endif
            @if ($version !== null)
                <section class="{{ $card }}">
                    <h2 class="text-[17px] font-bold text-fw-text">{{ __('forumwright::knowledge.checked') }}</h2>
                    <label class="mt-2 flex min-h-11 cursor-pointer items-center gap-3 text-fw-text"><input type="checkbox" wire:model="checked" class="size-5 shrink-0 accent-fw-accent"><span>{{ __('forumwright::knowledge.i_checked', ['version' => $version]) }}</span></label>
                    <p class="mt-1 text-[13.5px] text-fw-muted">{{ __('forumwright::knowledge.checked_help') }}</p>
                </section>
            @endif
            <section class="{{ $card }}">
                <h2 class="text-[17px] font-bold text-fw-text">{{ __('forumwright::knowledge.versions') }}</h2>
                @if ($versions->isEmpty())
                    <p class="mt-2 font-bold text-fw-text">{{ __('forumwright::knowledge.no_versions') }}</p>
                @else
                    <ul class="mt-2 divide-y divide-fw-line">
                        @foreach ($versions as $v)
                            <li class="flex items-center gap-3 py-2"><span class="min-w-0 flex-1"><b class="block text-fw-text">{{ __('forumwright::knowledge.version', ['n' => $v->number]) }}</b><span class="text-[13.5px] text-fw-muted">{{ \Forumwright\Models\KbArticle::ago($v->created_at) }}@if ($v->author) · {{ $v->author->display_name }}@endif</span></span>
                                @if ($loop->first && $live)<span class="fw-kb-pill is-ok">{{ __('forumwright::knowledge.live') }}</span>@else<button type="button" wire:click="restore({{ $v->number }})" wire:confirm="{{ __('forumwright::knowledge.restore_confirm') }}" x-on:click="leaving()" class="fw-kb-btn">{{ __('forumwright::knowledge.restore') }}</button>@endif</li>
                        @endforeach
                    </ul>
                @endif
                <p class="mt-2 text-[13.5px] text-fw-muted">{{ __('forumwright::knowledge.versions_help') }}</p>
            </section>
            @if ($article)
                <div class="flex flex-wrap gap-2.5">
                    @if ($live && $article->draft !== null)<button type="button" wire:click="discard" wire:confirm="{{ __('forumwright::knowledge.discard_confirm') }}" x-on:click="leaving()" class="fw-kb-btn">{{ __('forumwright::knowledge.discard') }}</button>@endif
                    @if ($live)<button type="button" wire:click="takeDown" wire:confirm="{{ __('forumwright::knowledge.take_down_confirm') }}" x-on:click="leaving()" class="fw-kb-btn">{{ __('forumwright::knowledge.take_down') }}</button>@endif
                    @if ($canDelete)<button type="button" wire:click="delete" wire:confirm="{{ __('forumwright::knowledge.delete_confirm') }}" x-on:click="leaving()" class="fw-kb-btn !text-fw-danger">{{ __('forumwright::knowledge.delete') }}</button>@endif
                </div>
            @endif
        </aside>
    </div>
</div>
