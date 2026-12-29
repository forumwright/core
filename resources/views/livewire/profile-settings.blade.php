<div class="mx-auto max-w-3xl">
    @include('forumwright::settings.nav')
    <div class="fw-card p-6 sm:p-8">
        <h1 class="text-2xl font-bold text-fw-text">{{ __('forumwright::members.your_profile') }}</h1>
        <form wire:submit="save" novalidate>
            <div class="mt-4 flex min-w-0 flex-wrap items-center gap-4">
                @if ($avatar && method_exists($avatar, 'isPreviewable') && $avatar->isPreviewable())
                    <span class="fw-avatar" style="inline-size: 72px"><img src="{{ $avatar->temporaryUrl() }}" alt=""></span>
                @else
                    @include('forumwright::partials.avatar', ['user' => $user, 'size' => 72])
                @endif
                <div class="min-w-0">
                    <label for="avatar" class="fw-btn fw-btn-ghost">{{ __('forumwright::members.choose_avatar') }}</label>
                    <input id="avatar" type="file" wire:model="avatar" data-fw-smaller="{{ (int) config('forumwright.avatar_max_kb', 4096) }}" accept="image/jpeg,image/png,image/gif,image/webp" class="sr-only">
                    @if ($user->avatar_path)
                        <button type="button" wire:click="removeAvatar" class="fw-btn fw-btn-quiet">{{ __('forumwright::members.remove_avatar') }}</button>
                    @endif
                    <p class="fw-help" wire:loading wire:target="avatar">{{ __('forumwright::ui.uploading') }}</p>
                    @error('avatar') <p class="fw-error" role="alert">{{ $message }}</p> @enderror
                </div>
            </div>

            <label for="display_name" class="fw-label">{{ __('forumwright::members.display_name') }}</label>
            <input id="display_name" type="text" wire:model="display_name" class="fw-input" maxlength="80" required>
            @error('display_name') <p class="fw-error" role="alert">{{ $message }}</p> @enderror

            <label for="handle" class="fw-label">{{ __('forumwright::members.handle') }}</label>
            <div class="flex min-w-0 items-center gap-1">
                <span class="fw-muted" aria-hidden="true">@</span>
                <input id="handle" type="text" wire:model="handle" class="fw-input" autocapitalize="none" spellcheck="false" maxlength="30" required>
            </div>
            <p class="fw-help">{{ __('forumwright::members.handle_help') }}</p>
            @error('handle') <p class="fw-error" role="alert">{{ $message }}</p> @enderror

            <div class="grid gap-x-4 sm:grid-cols-2">
                <div class="min-w-0">
                    <label for="pronouns" class="fw-label">{{ __('forumwright::members.pronouns') }}</label>
                    <input id="pronouns" type="text" wire:model="pronouns" class="fw-input" maxlength="40" placeholder="she/her">
                    @error('pronouns') <p class="fw-error" role="alert">{{ $message }}</p> @enderror
                </div>
                <div class="min-w-0">
                    <label for="location" class="fw-label">{{ __('forumwright::members.location') }}</label>
                    <input id="location" type="text" wire:model="location" class="fw-input" maxlength="80">
                    @error('location') <p class="fw-error" role="alert">{{ $message }}</p> @enderror
                </div>
            </div>

            <label for="website" class="fw-label">{{ __('forumwright::members.website') }}</label>
            <input id="website" type="url" wire:model="website" class="fw-input" maxlength="255" placeholder="https://" aria-describedby="website-help">
            <p id="website-help" class="fw-help">{{ __('forumwright::members.website_help') }}</p>
            @error('website') <p class="fw-error" role="alert">{{ $message }}</p> @enderror

            @php
                $palette = ['#1b2f5e', '#3b1d4a', '#0f3d3e', '#4a2511', '#1f2a44', '#3d1a2a'];
                $tint = $cover_color !== '' ? $cover_color : $palette[crc32($user->handle) % count($palette)];
                $bannerSrc = $banner && method_exists($banner, 'isPreviewable') && $banner->isPreviewable() ? $banner->temporaryUrl() : $user->bannerUrl();
            @endphp
            <p class="fw-label">{{ __('forumwright::members.banner') }}</p>
            <div class="fw-banner-edit relative aspect-[10/3] overflow-hidden rounded-2xl border border-fw-line" data-fw-banner-box style="background: linear-gradient(120deg, {{ $tint }}, color-mix(in oklab, {{ $tint }} 70%, #000))">
                @if ($bannerSrc)<img src="{{ $bannerSrc }}" alt="" class="absolute inset-0 h-full w-full cursor-grab touch-none select-none object-cover active:cursor-grabbing" style="object-position: 50% {{ $banner_focus }}%" data-fw-banner-img draggable="false">@endif
                <div class="absolute inset-0 grid place-items-center" wire:loading.flex wire:target="banner"><span class="rounded-full bg-black/60 px-3 py-1 text-sm font-semibold text-white">{{ __('forumwright::ui.uploading') }}</span></div>
            </div>
            <div class="mt-2.5 flex flex-wrap items-center gap-2">
                <label for="banner" class="fw-btn fw-btn-ghost">{{ $bannerSrc ? __('forumwright::members.banner_change') : __('forumwright::members.banner_choose') }}</label>
                <input id="banner" type="file" wire:model="banner" data-fw-smaller="{{ (int) config('forumwright.banner_max_kb', 8192) }}" accept="image/jpeg,image/png,image/gif,image/webp" class="sr-only">
                @if ($user->banner_path || $banner)
                    <button type="button" wire:click="removeBanner" class="fw-btn fw-btn-quiet">{{ __('forumwright::members.banner_remove') }}</button>
                @endif
            </div>
            @if ($bannerSrc)
                <div data-fw-banner-slider>
                <label for="banner_focus" class="mt-3 block text-sm font-semibold text-fw-text">{{ __('forumwright::members.banner_focus') }}</label>
                <input id="banner_focus" type="range" min="0" max="100" step="1" wire:model="banner_focus" data-fw-banner-focus class="mt-1 w-full accent-fw-accent">
                </div>
            @endif
            <p class="fw-help">{{ __('forumwright::members.banner_help') }}</p>
            @error('banner') <p class="fw-error" role="alert">{{ $message }}</p> @enderror

            <label for="cover_color" class="fw-label">{{ __('forumwright::members.cover_color') }}</label>
            <div class="flex items-center gap-3">
                <input id="cover_color" type="color" wire:model.live="cover_color" @if ($cover_color === '') x-data x-init="$el.value = @js($tint)" @endif class="h-11 w-16 cursor-pointer rounded-lg border border-fw-line bg-fw-surface p-1">
                @if ($cover_color !== '')<button type="button" wire:click="$set('cover_color', '')" class="fw-btn fw-btn-quiet">{{ __('forumwright::ui.reset') }}</button>@endif
            </div>
            @error('cover_color') <p class="fw-error" role="alert">{{ $message }}</p> @enderror

            <label for="bio" class="fw-label">{{ __('forumwright::members.bio') }}</label>
            <textarea id="bio" wire:model="bio" rows="4" maxlength="500" class="fw-input"></textarea>
            @error('bio') <p class="fw-error" role="alert">{{ $message }}</p> @enderror

            <fieldset class="mt-6 border-t border-fw-line pt-4">
                <legend class="fw-label !mt-0 text-lg">{{ __('forumwright::members.privacy') }}</legend>
                <label for="online_to" class="fw-label !mt-0">{{ __('forumwright::connections.online_to') }}</label>
                <select id="online_to" wire:model="online_to" class="fw-input">
                    <option value="everyone">{{ __('forumwright::connections.online_everyone') }}</option>
                    @if (app(\Forumwright\Members\Connections::class)->enabled())<option value="connections">{{ __('forumwright::connections.online_connections') }}</option>@endif
                    <option value="nobody">{{ __('forumwright::connections.online_nobody') }}</option>
                </select>
                <p class="mt-1 text-sm text-fw-muted">{{ __('forumwright::connections.online_help') }}</p>
            </fieldset>

            <fieldset class="mt-6 border-t border-fw-line pt-4">
                <legend class="fw-label !mt-0 text-lg">{{ __('forumwright::messages.settings_title') }}</legend>
                <label for="messages_from" class="fw-label">{{ __('forumwright::messages.settings_from') }}</label>
                <select id="messages_from" wire:model="messages_from" class="fw-input">
                    <option value="everyone">{{ __('forumwright::messages.from_everyone') }}</option>
                    <option value="following">{{ __('forumwright::messages.from_following') }}</option>
                    @if (app(\Forumwright\Members\Connections::class)->enabled())<option value="connections">{{ __('forumwright::messages.from_connections') }}</option>@endif
                    <option value="nobody">{{ __('forumwright::messages.from_nobody') }}</option>
                </select>
                <label class="mt-4 flex items-start gap-2 text-fw-text"><input type="checkbox" wire:model="share_read_receipts" class="mt-1 size-4 accent-fw-accent"><span>{{ __('forumwright::messages.settings_receipts') }}<span class="block text-sm text-fw-muted">{{ __('forumwright::messages.settings_receipts_help') }}</span></span></label>
                <label class="mt-3 flex items-center gap-2 text-fw-text"><input type="checkbox" wire:model="share_typing" class="size-4 accent-fw-accent">{{ __('forumwright::messages.settings_typing') }}</label>
                <label class="mt-3 flex items-start gap-2 text-fw-text"><input type="checkbox" wire:model="notify_message_email" class="mt-1 size-4 accent-fw-accent"><span>{{ __('forumwright::messages.settings_email') }}<span class="block text-sm text-fw-muted">{{ __('forumwright::messages.settings_email_help') }}</span></span></label>
            </fieldset>

            @php $aiHelper = app(\Forumwright\Helper\Setup::class); @endphp
            @if ($aiHelper->userId() !== null)
                <div id="ai" class="mt-6 flex items-start gap-3 border-t border-fw-line pt-4" style="scroll-margin-block-start: 110px">
                    @include('forumwright::helper.avatar', ['user' => app(\Forumwright\Helper\Account::class)->get(), 'size' => 44])
                    <label class="flex min-w-0 flex-1 cursor-pointer items-start gap-3 text-fw-text"><span class="min-w-0 flex-1"><b>{{ __('forumwright::helper.settings_title', ['helper' => $aiHelper->name()]) }}</b><span class="mt-0.5 block text-sm text-fw-muted">{{ __('forumwright::helper.settings_text', ['helper' => $aiHelper->name(), 'company' => \Forumwright\Helper\Companies::ALL[$aiHelper->company()]['name']]) }}</span>@if ($savedAi)<span class="mt-1 block text-sm text-fw-ok" role="status">{{ __('forumwright::ui.saved') }}</span>@endif</span><input type="checkbox" role="switch" wire:model.live="ai_posts" class="fwh-check"></label>
                </div>
                <style>.fwh-check{appearance:none;flex:none;position:relative;inline-size:50px;block-size:30px;border-radius:99px;background:#6b7686;cursor:pointer;margin:7px 0}.fwh-check::after{content:"";position:absolute;inset-block-start:4px;inset-inline-start:4px;inline-size:22px;block-size:22px;border-radius:50%;background:#fff}.fwh-check:checked{background:#2b59c3}.fwh-check:checked::after{inset-inline-start:24px}.fwh-check:focus-visible{outline:3px solid var(--fw-accent);outline-offset:2px}</style>
            @endif

            <p class="mt-4 text-sm"><a href="{{ route('forumwright.settings.notifications') }}" class="font-semibold">{{ __('forumwright::notifications.settings_link') }} →</a></p>

            <div class="mt-6 flex flex-wrap items-center gap-3">
                <button type="submit" class="fw-btn fw-btn-primary" wire:loading.attr="disabled">{{ __('forumwright::ui.save') }}</button>
                <a href="{{ route('forumwright.profile', $user->handle) }}">{{ __('forumwright::members.view_profile') }}</a>
                @if ($saved) <span class="text-fw-ok" role="status">{{ __('forumwright::ui.saved') }}</span> @endif
            </div>
        </form>
        @if ($networks !== [])
            @include('forumwright::networks.styles')
            <section class="fw-card mt-5 p-5" id="elsewhere" aria-labelledby="elsewhere-title">
                <h2 id="elsewhere-title" class="text-lg font-bold text-fw-text">{{ __('forumwright::networks.settings_title') }}</h2>
                <p class="mt-1 mb-3 text-[15px] text-fw-muted">{{ __('forumwright::networks.settings_text') }}</p>
                <ul>
                    @foreach ($networks as $rowNet)
                        <li class="flex items-center gap-3.5 border-t border-fw-line py-3" wire:key="net-{{ $rowNet['key'] }}">
                            @include('forumwright::networks.logo', ['key' => $rowNet['key'], 's' => 38])
                            <div class="min-w-0 flex-1"><b id="net-{{ $rowNet['key'] }}" class="text-fw-text">{{ $rowNet['name'] }}</b><span class="block text-sm break-words text-fw-muted">{{ $rowNet['text'] }}</span></div>
                            <button type="button" role="switch" class="fw-net-sw" aria-checked="{{ $rowNet['on'] ? 'true' : 'false' }}" aria-labelledby="net-{{ $rowNet['key'] }}" wire:click="elsewhere('{{ $rowNet['key'] }}', {{ $rowNet['on'] ? 'false' : 'true' }})" @if ($rowNet['key'] === 'fediverse' && $rowNet['on'] && $elsewhere > 0) wire:confirm="{{ trans_choice('forumwright::members.fed_takeback', $elsewhere, ['count' => number_format($elsewhere)]) }}" @endif><i></i></button>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
        @if (app(\Forumwright\Federation\Fed::class)->shares($user))
            @php $bsky = app(\Forumwright\Federation\Bluesky::class); $there = app(\Forumwright\Federation\BlueskyStatus::class)->account($user); @endphp
            <section class="fw-card mt-5 p-5" aria-labelledby="bsky-title">
                <div class="flex items-start gap-3">
                    <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-fw-accent-soft text-fw-accent" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><path d="M12 10.8c-1.1-2.1-4-6-6.7-7.9C2.7 1 1.7 1.4 1.1 1.7.3 2 .2 3.2.2 3.9c0 .7.4 5.6.6 6.4.8 2.7 3.6 3.6 6.2 3.3-3.8.6-7.2 2-2.8 6.9 4.9 5 6.7-1.1 7.6-4.2.9 3.1 2 9 7.5 4.2 4.2-4.2 1.1-6.3-2.7-6.9 2.6.3 5.5-.6 6.2-3.3.3-.8.6-5.7.6-6.4 0-.7-.1-1.9-.9-2.2-.7-.3-1.6-.6-4.2 1.2-2.8 1.9-5.7 5.8-6.8 7.9z"/></svg></span>
                    <div class="min-w-0">
                        <h2 id="bsky-title" class="font-bold text-fw-text">{{ __('forumwright::members.bluesky_title') }}</h2>
                        <p class="mt-1 text-sm text-fw-muted">@if ($there?->on){!! __('forumwright::members.bluesky_there', ['link' => '<a href="https://bsky.app/profile/'.e($bsky->handleFor($user)).'" target="_blank" rel="noopener noreferrer" class="font-semibold break-words"><bdi dir="ltr">@'.e($bsky->handleFor($user)).'</bdi></a>']) !!}@else{{ $there ? __('forumwright::members.bluesky_asked', ['handle' => "\u{2066}@".$bsky->handleFor($user)."\u{2069}"]) : __('forumwright::members.bluesky_help') }}@endif</p>
                    </div>
                </div>
                @if ($there && ! $there->on)
                    <div class="mt-4 rounded-xl bg-fw-bg p-3.5 text-sm text-fw-text">
                        @if ($there->note)<p class="break-words"><b>{{ __('forumwright::members.bluesky_says') }}</b> {{ $there->note }}</p>@else<p>{{ $there->gave_up ? __('forumwright::members.bluesky_no_reason') : __('forumwright::members.bluesky_wants') }}</p>@endif
                        @if ($there->gave_up)<p class="mt-2 text-fw-muted">{{ __('forumwright::members.bluesky_gave_up', ['count' => \Forumwright\Federation\BlueskyStatus::MAX_TRIES]) }}</p>@endif
                        @if ($there->again)
                            @php $again = \Forumwright\Members\Zones::reader($there->again); $day = $again->isToday() ? 'today' : ($again->isTomorrow() ? 'tomorrow' : null); @endphp
                            <p class="mt-2 text-fw-muted">{{ $day !== null ? __('forumwright::members.bluesky_again_'.$day, ['time' => $again->isoFormat('LT')]) : __('forumwright::members.bluesky_again', ['date' => ($again->isFuture() ? $again : now())->isoFormat('LL')]) }}</p>
                        @endif
                    </div>
                @elseif ($there && $there->posts->isNotEmpty())
                    <h3 class="mt-5 font-bold text-fw-text">{{ __('forumwright::members.bluesky_latest') }} <span class="text-sm font-normal text-fw-muted">{{ trans_choice('forumwright::members.bluesky_followers', $there->followers, ['count' => number_format($there->followers)]) }}</span></h3>
                    <ul class="mt-2 divide-y divide-fw-line">
                        @foreach ($there->posts->take(5) as $p)
                            <li class="flex items-center gap-3 py-2.5"><span class="min-w-0 flex-1"><span class="line-clamp-2 font-semibold break-words text-fw-text">{{ $p['text'] ?: __('forumwright::members.bluesky_picture') }}</span><span class="text-sm text-fw-muted">@if ($p['at']){{ \Illuminate\Support\Carbon::parse($p['at'])->diffForHumans() }} · @endif{{ trans_choice('forumwright::members.bluesky_likes', $p['likes'], ['count' => number_format($p['likes'])]) }} · {{ trans_choice('forumwright::members.bluesky_replies', $p['replies'], ['count' => number_format($p['replies'])]) }}</span></span><a href="{{ $p['url'] }}" target="_blank" rel="noopener noreferrer" class="inline-flex min-h-11 items-center font-bold" aria-label="{{ __('forumwright::members.bluesky_view_post', ['text' => $p['text']]) }}">{{ __('forumwright::members.bluesky_view') }}</a></li>
                        @endforeach
                    </ul>
                @elseif ($there)
                    <p class="mt-4 text-sm text-fw-muted">{{ __('forumwright::members.bluesky_none') }}</p>
                @endif
                <form method="POST" action="{{ route('forumwright.settings.bluesky') }}" class="mt-4">
                    @csrf
                    <input type="hidden" name="on" value="{{ $bsky->bridged($user) ? '0' : '1' }}">
                    @if ($there?->gave_up)<button type="submit" name="again" value="1" class="fw-btn fw-btn-primary me-2 mb-2">{{ __('forumwright::members.bluesky_ask') }}</button>@endif
                    <button type="submit" class="fw-btn {{ $bsky->bridged($user) ? 'fw-btn-ghost' : 'fw-btn-primary' }}">{{ $bsky->bridged($user) ? __('forumwright::members.bluesky_stop') : __('forumwright::members.bluesky_start') }}</button>
                    @error('bluesky')<p class="mt-2 text-sm font-semibold text-fw-danger">{{ $message }}</p>@enderror
                </form>
            </section>
        @endif
    </div>
</div>
