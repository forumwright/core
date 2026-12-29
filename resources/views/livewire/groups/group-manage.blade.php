<div class="flex flex-wrap items-start gap-5">
    <div class="flex min-w-0 flex-[999_1_34rem] flex-col gap-3.5">
        @error('manage')<p class="fw-error" role="alert">{{ $message }}</p>@enderror
        <section class="overflow-hidden rounded-[18px] bg-fw-surface shadow-[0_2px_10px_rgba(15,26,46,.06)]">
            <h2 class="bg-amber-50 px-5 py-4 text-lg font-bold text-amber-950 dark:bg-amber-950/40 dark:text-amber-100">{{ __('forumwright::groups.waiting') }} · {{ $pending->count() + $hidden->count() }}</h2>
            <h3 class="px-5 pt-3 text-sm font-bold text-fw-muted">{{ __('forumwright::groups.join_requests') }}</h3>
            @forelse ($pending as $p)
                @if ($p->user)
                    <div class="flex flex-wrap items-start gap-3 border-t border-fw-line px-5 py-3.5">
                        @include('forumwright::partials.avatar', ['user' => $p->user, 'size' => 38])
                        <div class="min-w-0 flex-[1_1_16rem]">
                            <p><strong class="text-fw-text">{{ $p->user->display_name }}</strong> <span class="text-fw-muted"><bdi dir="ltr">{{ '@'.$p->user->handle }}</bdi> · {{ $p->created_at?->diffForHumans() }}</span></p>
                            @if ($p->answer)<p class="mt-1.5 rounded-lg bg-fw-bg p-2.5 text-fw-text">“{{ $p->answer }}”</p>@endif
                        </div>
                        <span class="flex gap-1.5">
                            <button type="button" wire:click="approve({{ $p->user_id }})" class="fw-btn !min-h-9 bg-green-600 text-white">{{ __('forumwright::groups.approve') }}</button>
                            <button type="button" wire:click="decline({{ $p->user_id }})" class="fw-btn fw-btn-quiet !min-h-9">{{ __('forumwright::groups.decline') }}</button>
                        </span>
                    </div>
                @endif
            @empty
                <p class="border-t border-fw-line px-5 py-3.5 text-fw-muted">{{ __('forumwright::groups.no_requests') }}</p>
            @endforelse
            @if ($hidden->isNotEmpty())
                <h3 class="border-t border-fw-line px-5 pt-3 text-sm font-bold text-fw-muted">{{ __('forumwright::groups.hidden_posts') }}</h3>
                @foreach ($hidden as $h)
                    @php $h->setRelation('group', $group); @endphp
                    <a href="{{ $h->url() }}" class="block border-t border-fw-line px-5 py-3 no-underline hover:bg-fw-bg"><strong class="text-fw-text">{{ $h->title ?: \Illuminate\Support\Str::limit(\Forumwright\Content\RichText::plain($h->body), 80) }}</strong><span class="block text-sm text-fw-muted">{{ $h->author?->display_name }} · {{ $h->hidden_reason }}</span></a>
                @endforeach
            @endif
        </section>

        @if ($mayInvite)<livewire:forumwright.group-invitations :group="$group" :key="'invitations-'.$group->id" />@endif

        @if ($canFeature)
            <section class="flex flex-wrap items-center justify-between gap-3 rounded-[18px] bg-fw-surface p-5 shadow-[0_2px_10px_rgba(15,26,46,.06)]">
                <div class="min-w-0 flex-[1_1_18rem]">
                    <h2 class="flex items-center gap-2 text-lg font-bold text-fw-text">@if ($featured)<span class="rounded-full bg-amber-300 px-2.5 py-0.5 text-xs font-extrabold text-amber-950">★ {{ __('forumwright::groups.featured_badge') }}</span>@endif{{ __('forumwright::groups.feature_title') }}</h2>
                    <p class="mt-1 text-sm text-fw-muted">{{ $group->visibility === 'public' ? __('forumwright::groups.feature_help') : __('forumwright::groups.feature_private') }}</p>
                </div>
                @if ($group->visibility === 'public')
                    <button type="button" wire:click="toggleFeatured" class="fw-btn {{ $featured ? 'fw-btn-ghost' : 'fw-btn-primary' }}">{{ $featured ? __('forumwright::groups.unfeature') : __('forumwright::groups.feature') }}</button>
                @endif
            </section>
        @endif

        @if ($canManage)
            <form wire:submit="save" class="rounded-[18px] bg-fw-surface p-5 shadow-[0_2px_10px_rgba(15,26,46,.06)]">
                <h2 class="text-lg font-bold text-fw-text">{{ __('forumwright::groups.settings') }}</h2>
                <div class="grid gap-x-4 sm:grid-cols-[1fr_auto]">
                    <div><label for="m-name" class="fw-label">{{ __('forumwright::groups.name') }}</label><input id="m-name" type="text" wire:model="name" maxlength="80" class="fw-input">@error('name')<p class="fw-error">{{ $message }}</p>@enderror</div>
                    <div><label for="m-color" class="fw-label">{{ __('forumwright::groups.color') }}</label><input id="m-color" type="color" wire:model="color" class="h-11 w-16 cursor-pointer rounded-lg border border-fw-line bg-fw-surface p-1"></div>
                </div>
                @php $gb = $banner && method_exists($banner, 'isPreviewable') && $banner->isPreviewable() ? $banner->temporaryUrl() : $group->bannerUrl(); @endphp
                <p class="fw-label">{{ __('forumwright::groups.banner') }}</p>
                <div class="relative aspect-[5/1] overflow-hidden rounded-2xl border border-fw-line" data-fw-banner-box style="background: linear-gradient(120deg, {{ $color }}, color-mix(in oklab, {{ $color }} 70%, #000))">
                    @if ($gb)<img src="{{ $gb }}" alt="" class="absolute inset-0 h-full w-full cursor-grab touch-none select-none object-cover active:cursor-grabbing" style="object-position: 50% {{ $banner_focus }}%" data-fw-banner-img draggable="false">@endif
                    <div class="absolute inset-0 grid place-items-center" wire:loading.flex wire:target="banner"><span class="rounded-full bg-black/60 px-3 py-1 text-sm font-semibold text-white">{{ __('forumwright::ui.uploading') }}</span></div>
                </div>
                <div class="mt-2.5 flex flex-wrap items-center gap-2">
                    <label for="m-banner" class="fw-btn fw-btn-ghost">{{ $gb ? __('forumwright::members.banner_change') : __('forumwright::members.banner_choose') }}</label>
                    <input id="m-banner" type="file" wire:model="banner" data-fw-smaller="{{ (int) config('forumwright.banner_max_kb', 8192) }}" accept="image/jpeg,image/png,image/gif,image/webp" class="sr-only">
                    @if ($group->banner_path || $banner)<button type="button" wire:click="removeBanner" class="fw-btn fw-btn-quiet">{{ __('forumwright::members.banner_remove') }}</button>@endif
                </div>
                @if ($gb)
                    <div data-fw-banner-slider>
                    <label for="m-banner-focus" class="mt-3 block text-sm font-semibold text-fw-text">{{ __('forumwright::members.banner_focus') }}</label>
                    <input id="m-banner-focus" type="range" min="0" max="100" step="1" wire:model="banner_focus" data-fw-banner-focus class="mt-1 w-full accent-fw-accent">
                    </div>
                @endif
                <p class="fw-help">{{ __('forumwright::groups.banner_help') }}</p>
                @error('banner')<p class="fw-error" role="alert">{{ $message }}</p>@enderror
                <label for="m-tag" class="fw-label">{{ __('forumwright::groups.tagline') }}</label><input id="m-tag" type="text" wire:model="tagline" maxlength="160" class="fw-input">
                <label for="m-about" class="fw-label">{{ __('forumwright::groups.about') }}</label><textarea id="m-about" wire:model="about" rows="4" class="fw-input"></textarea>
                <label for="m-rules" class="fw-label">{{ __('forumwright::groups.rules') }}</label><textarea id="m-rules" wire:model="rules" rows="3" class="fw-input"></textarea>
                <label for="m-topic" class="fw-label">{{ __('forumwright::groups.topic') }}</label><input id="m-topic" type="text" wire:model="category" maxlength="40" class="fw-input">
                <fieldset class="mt-4"><legend class="fw-label !mt-0">{{ __('forumwright::groups.who_can_join') }}</legend>
                    <div class="grid gap-2.5 sm:grid-cols-2">
                        @foreach (['public', 'private'] as $v)
                            <label class="cursor-pointer rounded-2xl border-2 p-3.5 {{ $visibility === $v ? 'border-fw-accent bg-fw-accent-soft' : 'border-fw-line' }}"><input type="radio" wire:model.live="visibility" value="{{ $v }}" class="sr-only"><strong class="block text-fw-text">{{ __('forumwright::groups.'.$v) }}</strong><span class="text-sm text-fw-muted">{{ __('forumwright::groups.'.$v.'_help') }}</span></label>
                        @endforeach
                    </div>
                </fieldset>
                @if ($elsewhere > 0)<p class="fw-takeback" role="status">{{ trans_choice('forumwright::members.fed_takeback_group', $elsewhere, ['count' => number_format($elsewhere)]) }}</p>@endif
                @if ($visibility === 'private')<label for="m-q" class="fw-label">{{ __('forumwright::groups.join_question') }}</label><input id="m-q" type="text" wire:model="join_question" maxlength="200" class="fw-input">@endif
                <div class="mt-5 flex items-center gap-3"><button type="submit" class="fw-btn fw-btn-primary">{{ __('forumwright::groups.save') }}</button>@if ($saved)<span class="text-fw-ok" role="status">{{ __('forumwright::groups.saved') }}</span>@endif</div>
            </form>
        @endif
    </div>
    <aside class="flex min-w-0 flex-[1_1_18rem] flex-col gap-3.5 lg:max-w-[22rem]">
        <section class="fw-card p-4">
            <h2 class="font-bold text-fw-text">{{ __('forumwright::groups.staff') }}</h2>
            <ul class="mt-2.5 flex flex-col gap-2.5">
                @foreach ($staff as $s)
                    @if ($s->user)
                        <li class="flex min-w-0 items-center gap-2.5">
                            @include('forumwright::partials.avatar', ['user' => $s->user, 'size' => 32])
                            <span class="min-w-0 flex-1"><span class="block truncate font-semibold text-fw-text">{{ $s->user->display_name }}</span><span class="text-[13px] text-fw-muted">{{ __('forumwright::groups.'.$s->role) }}</span></span>
                            @include('forumwright::groups.partials.person-menu', ['m' => $s])
                        </li>
                    @endif
                @endforeach
            </ul>
            @if ($canManage)
                <form wire:submit="makeModerator" class="mt-3.5">
                    <label for="m-mod" class="fw-label !mt-0 text-sm">{{ __('forumwright::groups.add_moderator') }}</label>
                    <div class="flex gap-2"><input id="m-mod" type="text" autocapitalize="none" autocorrect="off" autocomplete="off" spellcheck="false" wire:model="newModerator" placeholder="@handle" class="fw-input !py-2"><button type="submit" class="fw-btn fw-btn-ghost !min-h-10 shrink-0">{{ __('forumwright::groups.add') }}</button></div>
                    @error('newModerator')<p class="fw-error" role="alert">{{ $message }}</p>@enderror
                    @if ($added !== '')<p class="mt-2 text-sm font-semibold text-fw-ok" role="status">✓ {{ __('forumwright::groups.is_moderator_now', ['name' => $added]) }}</p>
                    @else<p class="fw-help">{{ __('forumwright::groups.add_moderator_help') }}</p>@endif
                </form>
            @endif
        </section>
        @if ($keptOut->isNotEmpty())
            <section class="fw-card p-4">
                <h2 class="font-bold text-fw-text">{{ __('forumwright::groups.kept_out') }}</h2>
                <p class="mt-1 text-sm text-fw-muted">{{ __('forumwright::groups.kept_out_help') }}</p>
                <ul class="mt-2.5 flex flex-col gap-2.5">
                    @foreach ($keptOut as $k)
                        @if ($k->user)
                            <li wire:key="out-{{ $k->user_id }}" class="flex min-w-0 items-center gap-2.5">
                                @include('forumwright::partials.avatar', ['user' => $k->user, 'size' => 32])
                                <span class="min-w-0 flex-1"><span class="block truncate font-semibold text-fw-text">{{ $k->user->display_name }}</span><span class="text-[13px] text-fw-muted">{{ \Forumwright\Members\Zones::reader($k->created_at)?->isoFormat('ll') }}</span></span>
                                <button type="button" wire:click="allowAgain({{ $k->user_id }})" class="fw-btn fw-btn-ghost !min-h-11 shrink-0 text-sm">{{ __('forumwright::groups.allow_again') }}</button>
                            </li>
                        @endif
                    @endforeach
                </ul>
            </section>
        @endif
        <x-forumwright::slot name="group.manage" :group="$group" :manage="$canManage" />
        @if ($group->course_id === null)<livewire:forumwright.group-people :group="$group" :key="'people-'.$group->id" />@endif
    </aside>
    @if ($canManage && $group->course_id === null)<livewire:forumwright.group-delete :group="$group" :key="'delete-'.$group->id" />@endif
</div>
