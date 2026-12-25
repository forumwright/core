@extends('forumwright::layouts.app', ['title' => $user->display_name])

@php
    // A cover colour the member picked, or one of a few calm defaults chosen from their handle.
    $palette = ['#1b2f5e', '#3b1d4a', '#0f3d3e', '#4a2511', '#1f2a44', '#3d1a2a'];
    $cover = $user->cover_color ?: $palette[crc32($user->handle) % count($palette)];
@endphp

@section('content')
    @if ($user->awaiting_approval_at !== null)<p class="fw-status mb-4" role="note">{{ __('forumwright::members.'.($user->is(auth()->user()) ? 'waits_you' : 'waits_team'), ['name' => $user->display_name]) }}</p>@endif
    <article class="fw-card !rounded-[20px] shadow-[0_10px_30px_rgba(15,26,46,.10)]">
        <div aria-hidden="true" class="relative h-44 overflow-hidden rounded-t-[20px] sm:h-72" style="background: radial-gradient(circle at 18% 30%, color-mix(in oklab, {{ $cover }} 40%, #ffb86b) 0, transparent 40%), radial-gradient(circle at 82% 22%, color-mix(in oklab, {{ $cover }} 45%, #7aa2ff) 0, transparent 42%), radial-gradient(circle at 60% 95%, color-mix(in oklab, {{ $cover }} 50%, #e85d75) 0, transparent 40%), linear-gradient(120deg, {{ $cover }}, color-mix(in oklab, {{ $cover }} 70%, #000))">
            @if ($user->banner_path)<img src="{{ $user->bannerUrl() }}" alt="" class="absolute inset-0 h-full w-full object-cover" style="object-position: 50% {{ $user->banner_focus }}%" fetchpriority="high">@endif
        </div>

        <div class="flex flex-wrap items-end gap-4 px-5 pb-4 sm:px-7">
            <span class="relative -mt-12 shrink-0 rounded-full" style="{{ $helper ? 'border-radius: 38px; ' : '' }}box-shadow: 0 0 0 6px var(--fw-surface)">
                @include($helper ? 'forumwright::helper.avatar' : 'forumwright::partials.avatar', ['user' => $user, 'size' => 124])
                @if ($online)<span class="absolute end-2 bottom-2 size-5 rounded-full bg-green-500" style="box-shadow: 0 0 0 4px var(--fw-surface)" title="{{ __('forumwright::members.online') }}"><span class="sr-only">{{ __('forumwright::members.online') }}</span></span>@endif
            </span>
            <div class="min-w-0 flex-[1_1_16rem] pb-1">
                <h1 class="break-words text-2xl font-extrabold text-fw-text sm:text-3xl">{{ $user->display_name }}@if ($helper) @include('forumwright::helper.styles')@include('forumwright::helper.badge')@endif</h1>
                <p class="mt-0.5 text-fw-muted"><bdi dir="ltr">{{ '@'.$user->handle }}</bdi>@if ($user->pronouns) · {{ $user->pronouns }}@endif @if ($user->location) · {{ $user->location }}@endif</p>
                @if ($memberLabels->isNotEmpty())
                    <p class="mt-1.5 flex flex-wrap gap-1.5">
                        @foreach ($memberLabels as $ml)
                            <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-extrabold" style="background: color-mix(in oklab, {{ $ml->color }} 14%, var(--fw-surface)); color: color-mix(in oklab, {{ $ml->color }} 70%, var(--fw-text))">@include('forumwright::partials.connection-icon', ['icon' => $ml->icon, 'size' => 12]){{ $ml->name }}</span>
                        @endforeach
                    </p>
                @endif
                @php $fed = app(\Forumwright\Federation\Fed::class); @endphp
                @if ($fed->shares($user))
                    @php
                        $fedFollowers = \Illuminate\Support\Facades\DB::table('fed_followers')->where('owner_type', 'user')->where('owner_id', $user->id)->count();
                        $isMe = auth()->id() === $user->id;
                        $where = $isMe && $fedFollowers > 0 ? \Illuminate\Support\Facades\DB::table('fed_followers')->join('fed_remote_actors', 'fed_remote_actors.id', '=', 'fed_followers.remote_actor_id')
                            ->where('fed_followers.owner_type', 'user')->where('fed_followers.owner_id', $user->id)
                            ->select('fed_remote_actors.domain', \Illuminate\Support\Facades\DB::raw('count(*) as n'))->groupBy('fed_remote_actors.domain')->orderByDesc('n')->limit(10)->get() : collect();
                    @endphp
                    <div class="mt-1.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-fw-muted" x-data="{ copied: false }">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/></svg>
                        <span class="sr-only">{{ __('forumwright::members.fed_handle') }}</span>
                        <span class="font-semibold text-fw-text"><bdi dir="ltr">{{ $fed->handleOf($user) }}</bdi></span>
                        <button type="button" class="rounded-full bg-fw-bg px-2 py-0.5 text-xs font-bold text-fw-text hover:bg-fw-accent-soft" x-on:click="navigator.clipboard?.writeText(@js($fed->handleOf($user))); copied = true; setTimeout(() => copied = false, 1500)"><span x-show="! copied">{{ __('forumwright::members.fed_copy') }}</span><span x-show="copied" x-cloak>{{ __('forumwright::members.fed_copied') }}</span></button>
                        <span>{{ trans_choice('forumwright::members.fed_followers', $fedFollowers, ['count' => number_format($fedFollowers)]) }}</span>
                        @if ($where->isNotEmpty())
                            <details class="w-full"><summary class="cursor-pointer font-semibold text-fw-accent">{{ __('forumwright::members.fed_followers_where') }}</summary>
                                <ul class="mt-1.5 flex flex-wrap gap-1.5">@foreach ($where as $w)<li class="rounded-full bg-fw-bg px-2.5 py-0.5 text-xs font-semibold text-fw-text">{{ $w->domain }} · {{ $w->n }}</li>@endforeach</ul>
                            </details>
                        @endif
                    </div>
                @endif
            </div>
            <div class="flex flex-wrap items-center gap-2 pb-1">
                @if ($isSelf)
                    <a href="{{ route('forumwright.settings.profile') }}" class="fw-btn fw-btn-ghost">{{ __('forumwright::members.edit_profile') }}</a>
                @else
                    @if ($canConnect)
                        <livewire:forumwright.connect-button :user="$user" />
                    @endif
                    @if ($canFollow)
                        <livewire:forumwright.follow-button :user="$user" :following="$viewerFollows" />
                    @endif
                    @if ($canMessage)
                        <a href="{{ route('forumwright.messages.new', ['to' => $user->handle]) }}" data-fw-chat-user="{{ $user->id }}" class="fw-btn fw-btn-ghost">{{ __('forumwright::messages.message_button') }}</a>
                    @endif
                    @auth
                        <livewire:forumwright.profile-actions :user="$user" :blocked="$iBlocked" />
                    @endauth
                @endif
            </div>
        </div>

        <div class="flex flex-wrap items-start gap-6 px-5 pb-5 sm:px-7">
            <div class="min-w-0 flex-[1_1_24rem]">
                @if ($user->bio)
                    <p class="whitespace-pre-line break-words text-[17px] leading-relaxed text-fw-text">{{ $user->bio }}</p>
                @elseif ($isSelf)
                    <p class="text-fw-muted">{{ __('forumwright::members.no_bio_self') }} <a href="{{ route('forumwright.settings.profile') }}" class="underline">{{ __('forumwright::members.add_bio') }}</a></p>
                @endif
                @if ($helper)<p class="mt-3 text-fw-text">{{ __('forumwright::helper.profile') }}</p>@endif
                @if ($roles->isNotEmpty())
                    <p class="mt-3 flex flex-wrap gap-2">
                        @foreach ($roles as $role)
                            <span class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-full border border-fw-line px-3 py-1 text-sm font-bold text-fw-text"><span class="size-2.5 rounded-full" style="background: {{ $role->color }}"></span>{{ $role->name }}</span>
                        @endforeach
                    </p>
                @endif
                @if ($user->website && str_starts_with(strtolower($user->website), 'https://'))
                    <p class="mt-3 text-sm font-semibold"><a href="{{ $user->website }}" rel="nofollow ugc noopener me" target="_blank" class="break-all">{{ preg_replace('~^https?://(www\.)?~', '', rtrim($user->website, '/')) }}</a></p>
                @endif
                @if ($sharedConnections['count'] > 0)
                    <p class="mt-4 flex items-center gap-2 text-sm text-fw-muted">
                        <span class="flex">@foreach ($sharedConnections['people'] as $i => $m)<span class="rounded-full {{ $i ? '-ms-2' : '' }}" style="box-shadow: 0 0 0 2px var(--fw-surface)">@include('forumwright::partials.avatar', ['user' => $m, 'size' => 26])</span>@endforeach</span>
                        <span><b class="text-fw-text">{{ trans_choice('forumwright::connections.mutual', $sharedConnections['count'], ['count' => number_format($sharedConnections['count'])]) }}</b> · {{ trans_choice('forumwright::connections.mutual_names', max(0, $sharedConnections['count'] - 2), ['names' => $sharedConnections['people']->take(2)->map(fn ($p) => $p->firstName())->join(', '), 'count' => number_format(max(0, $sharedConnections['count'] - 2))]) }}</span>
                    </p>
                @elseif ($mutualCount > 0)
                    <p class="mt-4 flex items-center gap-2 text-sm text-fw-muted">
                        <span class="flex">@foreach ($mutual as $i => $m)<span class="rounded-full {{ $i ? '-ms-2' : '' }}" style="box-shadow: 0 0 0 2px var(--fw-surface)">@include('forumwright::partials.avatar', ['user' => $m, 'size' => 26])</span>@endforeach</span>
                        <span>{{ trans_choice('forumwright::members.followed_by_known', $mutualCount, ['names' => $mutual->pluck('display_name')->take(2)->join(', '), 'count' => max(0, $mutualCount - 2)]) }}</span>
                    </p>
                @endif
            </div>
            <div class="grid min-w-0 {{ $helper ? '' : 'flex-[1_1_20rem] grid-cols-3' }} gap-2.5">
                @unless ($helper)
                <a href="{{ route('forumwright.profile.followers', $user->handle) }}" class="rounded-2xl bg-fw-bg p-3 text-center no-underline hover:ring-2 hover:ring-fw-accent-soft">
                    <span class="block text-sm text-fw-muted">{{ __('forumwright::members.followers_label') }}</span><span class="block mt-0.5 text-2xl font-extrabold text-fw-text">{{ number_format($user->followers_count) }}</span>
                </a>
                <a href="{{ route('forumwright.profile.following', $user->handle) }}" class="rounded-2xl bg-fw-bg p-3 text-center no-underline hover:ring-2 hover:ring-fw-accent-soft">
                    <span class="block text-sm text-fw-muted">{{ __('forumwright::members.following_label') }}</span><span class="block mt-0.5 text-2xl font-extrabold text-fw-text">{{ number_format($user->following_count) }}</span>
                </a>
                @endunless
                <div class="rounded-2xl bg-fw-bg p-3 text-center">
                    <span class="block text-sm text-fw-muted">{{ __('forumwright::members.joined_label') }}</span><span class="block mt-0.5 text-lg font-extrabold text-fw-text">{{ $user->created_at?->isoFormat('MMM YYYY') }}</span>
                </div>
            </div>
        </div>

        <nav data-fw-scroll-hint aria-label="{{ __('forumwright::members.profile_sections') }}" class="flex gap-1 overflow-x-auto border-t border-fw-line px-4 text-[15px] font-semibold">
            <a href="{{ route('forumwright.profile', $user->handle) }}" aria-current="page" class="whitespace-nowrap px-3 py-3.5 text-fw-text no-underline shadow-[inset_0_-3px_0_var(--fw-accent)]">{{ __('forumwright::members.tab_about') }}</a>
            @foreach ($labelTabs as $tab)
                <a href="{{ route('forumwright.profile.connections', [$user->handle, $tab['label']->key]) }}" class="whitespace-nowrap px-3 py-3.5 text-fw-muted no-underline hover:text-fw-text">{{ $tab['label']->plural }} <span>{{ number_format($tab['n']) }}</span></a>
            @endforeach
            @unless ($helper)
            <a href="{{ route('forumwright.profile.followers', $user->handle) }}" class="whitespace-nowrap px-3 py-3.5 text-fw-muted no-underline hover:text-fw-text">{{ __('forumwright::members.followers_label') }} {{ number_format($user->followers_count) }}</a>
            <a href="{{ route('forumwright.profile.following', $user->handle) }}" class="whitespace-nowrap px-3 py-3.5 text-fw-muted no-underline hover:text-fw-text">{{ __('forumwright::members.following_label') }} {{ number_format($user->following_count) }}</a>
            @endunless
            <x-forumwright::slot name="profile.tabs" :user="$user" />
        </nav>
    </article>@if (! $helper && $user->fed_remote_actor_id === null && ($underHead = trim(app(\Forumwright\View\Slots::class)->render('profile.under_head', ['user' => $user])->toHtml())) !== '')<div class="mt-5 grid gap-5">{!! $underHead !!}</div>@endif

    @if ($user->fed_remote_actor_id && ($someone = app(\Forumwright\Networks\Outsiders::class)->card($user->id, auth()->user())))<div class="mt-5">@include('forumwright::networks.person')</div>@endif

    @if ($dossier !== null)
        @include('forumwright::profile.dossier')
    @endif

    @if ($finishedCourses->isNotEmpty())
        <section class="mt-5 fw-card p-5 sm:p-6" aria-labelledby="finished-courses">
            <h2 id="finished-courses" class="text-lg font-bold text-fw-text">{{ __('forumwright::courses.finished_courses') }}</h2>
            <ul class="mt-3 flex flex-wrap gap-2.5">
                @foreach ($finishedCourses as $fc)
                    <li><a href="{{ $fc->url() }}" class="inline-flex min-h-11 items-center gap-2.5 rounded-full border border-fw-line bg-fw-surface py-1.5 ps-1.5 pe-4 font-semibold text-fw-text no-underline hover:border-fw-accent">
                        <span class="grid size-8 place-items-center rounded-full text-sm font-black text-white" style="background: {{ $fc->color }}" aria-hidden="true">✓</span>{{ $fc->title }}</a></li>
                @endforeach
            </ul>
        </section>
    @endif

    @include('forumwright::profile.activity')
@endsection
