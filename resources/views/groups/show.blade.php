@extends('forumwright::layouts.app', [
    'title' => $group->name,
    'description' => $group->tagline ?: \Illuminate\Support\Str::limit((string) $group->about, 160),
    'canonical' => $group->url().($tab !== 'posts' ? '?tab='.$tab : ''),
    'noindex' => ! $open || in_array($tab, ['manage'], true),
    'wide' => true,
])

@php
    $base = $group->url();
    $tabs = ['posts' => __('forumwright::groups.tab_posts'), ...array_map(fn (array $one) => $one['label'], $added), 'members' => __('forumwright::groups.tab_members'), 'about' => __('forumwright::groups.tab_about')];
    if ($canModerate) { $tabs['manage'] = __('forumwright::groups.tab_manage'); }
@endphp

@section('content')
    @if ($invite || $mayInvite)@vite('resources/css/invites.css')@endif
    <div class="mx-auto max-w-6xl">
        @if ($invite)
            <section class="fw-gi-hero is-small mb-4"><p class="fw-gi-eye">{{ __('forumwright::groups.invited') }}</p>@include('forumwright::groups.partials.invite-from', ['code' => null, 'signUps' => true, 'pay' => app(\Forumwright\Groups\JoinGates::class)->label($group)])</section>
        @endif
        <section class="overflow-hidden rounded-[20px] bg-fw-surface shadow-[0_10px_30px_rgba(15,26,46,.10)]">
            @include('forumwright::groups.partials.cover', ['group' => $group, 'class' => 'h-36 sm:h-48'])
            <div class="px-5 sm:px-7">
                <div class="relative z-10 -mt-12">@include('forumwright::groups.partials.icon', ['group' => $group, 'size' => 96, 'ring' => 6])</div>
            </div>
            <div class="flex flex-wrap items-center gap-4 px-5 pt-3.5 pb-4 sm:px-7">
                <div class="min-w-0 flex-[1_1_20rem]">
                    <h1 class="break-words text-2xl font-extrabold text-fw-text sm:text-3xl">{{ $group->name }}</h1>
                    <p class="mt-1 text-fw-muted">
                        @if ($group->tagline){{ $group->tagline }} · @endif{{ $group->isPrivate() ? __('forumwright::groups.private') : __('forumwright::groups.public') }} ·
                        <strong class="text-fw-text">{{ number_format($group->members_count) }}</strong> {{ trans_choice('forumwright::groups.members', $group->members_count, ['count' => '']) }}
                    </p>
                    @if ($open && app(\Forumwright\Federation\Fed::class)->enabled())
                        <p class="mt-1 text-sm text-fw-muted"><span class="sr-only">{{ __('forumwright::members.fed_handle') }}</span><bdi dir="ltr">{{ '@'.$group->slug.'@'.app(\Forumwright\Federation\Fed::class)->host() }}</bdi></p>
                    @endif
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    @if ($mayInvite)<button type="button" x-data x-on:click="$dispatch('group-invite', { tab: 'name' })" class="fw-btn fw-btn-primary"><x-fw::icon name="user-plus" :size="18" />{{ __('forumwright::groups.invite') }}</button>@endif
                    @if ($membership?->state === 'active' && $membership->role !== 'member')
                        <span class="rounded-full bg-violet-100 px-3.5 py-2 text-sm font-bold text-violet-900 dark:bg-violet-950/60 dark:text-violet-100">{{ $membership->role === 'owner' ? __('forumwright::groups.you_own') : __('forumwright::groups.you_moderate') }}</span>
                    @endif
                    @unless ($invite)<livewire:forumwright.join-group :group="$group" :key="'join-'.$group->id" />@endunless
                    @if ($canView || app(\Forumwright\Members\Mutes::class)->has($viewer, 'group', $group->id))
                        @include('forumwright::partials.mute-button', ['kind' => 'group', 'value' => $group->id, 'label' => __('forumwright::members.mute'), 'class' => 'fw-btn fw-btn-ghost'])
                    @endif
                </div>
            </div>
            {{-- The only owner pressed Leave (join-button). --}}
            <div hidden x-data x-on:group-only-owner.window="$el.hidden = false; $refs.go.focus()" role="alert" class="mx-5 mb-4 rounded-2xl bg-amber-100 p-4 text-amber-950 sm:mx-7 dark:bg-amber-950/60 dark:text-amber-100">
                <p class="font-bold">{{ __('forumwright::groups.only_owner') }}</p>
                <p class="mt-0.5 text-sm">{{ __('forumwright::groups.only_owner_help') }}</p>
                <a href="{{ $base }}?tab=members" x-ref="go" class="fw-btn fw-btn-primary mt-3">{{ __('forumwright::groups.only_owner_go') }}</a>
            </div>
            <nav aria-label="{{ $group->name }}" class="fw-tabs fw-tabs-line flex gap-x-1 border-t border-fw-line px-4 text-[15px] font-semibold">
                @foreach ($tabs as $key => $label)
                    <a href="{{ $base.($key === 'posts' ? '' : '?tab='.$key) }}" @if ($tab === $key) aria-current="page" @endif
                       class="whitespace-nowrap px-3 py-3.5 no-underline {{ $tab === $key ? 'text-fw-text shadow-[inset_0_-3px_0_var(--fw-accent)]' : 'text-fw-muted hover:text-fw-text' }}">{{ $label }}@isset($added[$key]['count']) <span class="ms-1 rounded-full bg-fw-accent-soft px-2 py-0.5 text-xs font-bold text-fw-text">{{ number_format($added[$key]['count']) }}</span>@endisset</a>
                @endforeach
            </nav>
        </section>

        @php $explain = isset($added[$tab]) ? $added[$tab]['help'] : __('forumwright::groups.explain_'.$tab, ['group' => $group->name]); @endphp
        @if (filled($explain))<p class="mx-0.5 mt-4 flex items-center gap-2 text-sm text-fw-muted"><span aria-hidden="true" class="size-2 shrink-0 rounded-full {{ $tab === 'manage' ? 'bg-fw-danger' : 'bg-fw-accent' }}"></span>{{ $explain }}</p>@endif

        @if (! $canView)
            <div class="fw-card mt-3 p-8 text-center">
                <p class="text-lg font-bold text-fw-text">{{ __('forumwright::groups.private_locked') }}</p>
                <p class="mt-1 text-fw-muted">{{ app(\Forumwright\Groups\JoinGates::class)->label($group) ? __('forumwright::groups.private_locked_members') : __('forumwright::groups.private_locked_help') }}</p>
                <x-forumwright::slot name="group.locked" :group="$group" />
                <div class="mt-4 inline-flex"><livewire:forumwright.join-group :group="$group" :wide="true" :key="'join2-'.$group->id" /></div>
            </div>
        @elseif ($tab === 'posts')
            <div class="mt-3 flex flex-wrap items-start gap-5">
                <div class="flex min-w-0 flex-[999_1_34rem] flex-col gap-3.5">
                    @if ($canPost)
                        <livewire:forumwright.post-composer :group="$group" :key="'composer-'.$group->id" />
                    @endif
                    <div class="flex flex-wrap items-center gap-1.5" role="tablist" aria-label="Sort">
                        @foreach (['hot', 'new', 'top'] as $s)
                            <a href="{{ $base.($s === 'hot' ? '' : '?sort='.$s) }}" role="tab" aria-selected="{{ $sort === $s ? 'true' : 'false' }}"
                               class="inline-flex min-h-9 items-center rounded-full px-3.5 text-sm font-bold no-underline {{ $sort === $s ? 'bg-fw-text text-fw-surface' : 'bg-fw-surface text-fw-muted shadow-sm hover:text-fw-text' }}">{{ __('forumwright::groups.sort_'.$s) }}</a>
                        @endforeach
                        <span class="ms-auto text-sm text-fw-muted">{{ __('forumwright::groups.sort_'.$sort.'_help') }}</span>
                    </div>
                    @include('forumwright::partials.live-list', ['list' => 'group:'.$group->id, 'private' => ! $open, 'on' => in_array($sort, ['hot', 'new'], true)])
                    @php app(\Forumwright\Embeds\Embeds::class)->prime(collect($posts->items())->pluck('body')) @endphp
                    @forelse ($posts as $post)
                        @include('forumwright::groups.partials.post-card', ['post' => $post, 'voted' => $voted[$post->id] ?? false])
                    @empty
                        <div class="fw-card p-8 text-center"><p class="text-lg font-bold text-fw-text">{{ __('forumwright::groups.no_posts') }}</p><p class="mt-1 text-fw-muted">{{ __('forumwright::groups.no_posts_help', ['group' => $group->name]) }}</p></div>
                    @endforelse
                    @if ($posts->hasPages())
                        <nav class="flex justify-between gap-2" aria-label="{{ __('forumwright::ui.pages') }}">
                            @if ($posts->previousPageUrl())<a href="{{ $posts->previousPageUrl() }}" class="fw-btn fw-btn-ghost" rel="prev">{{ __('forumwright::ui.newer') }}</a>@else<span></span>@endif
                            @if ($posts->nextPageUrl())<a href="{{ $posts->nextPageUrl() }}" class="fw-btn fw-btn-ghost" rel="next">{{ __('forumwright::ui.older') }}</a>@endif
                        </nav>
                    @endif
                </div>
                @include('forumwright::groups.partials.sidebar')
            </div>
        @elseif ($tab === 'members')
            @if ($canModerate && $group->course_id === null)<livewire:forumwright.group-people :group="$group" :key="'people-'.$group->id" />@endif
            <div class="fw-card mt-3">
                <ul class="divide-y divide-fw-line px-4">
                    @forelse ($members as $m)
                        @php $u = $m->user; @endphp
                        @if ($u)
                            <li class="flex min-w-0 items-center gap-3 py-3">
                                @include('forumwright::partials.avatar', ['user' => $u, 'size' => 44])
                                <div class="min-w-0 flex-1">{{ \Forumwright\View\Names::open($u) }}<a href="{{ route('forumwright.profile', $u->handle) }}" class="block truncate font-semibold text-fw-text no-underline transition-colors hover:text-fw-accent">{{ $u->display_name }}</a>{{ \Forumwright\View\Names::beside($u) }}<p class="truncate text-sm text-fw-muted"><bdi dir="ltr">{{ '@'.$u->handle }}</bdi>@if ($u->bio) · {{ $u->bio }}@endif</p>@if ($canModerate && ($m->by_link || $m->host))<p class="truncate text-sm text-fw-muted">{{ $m->by_link ? __('forumwright::groups.came_link') : __('forumwright::groups.came_by', ['name' => $m->host->display_name]) }}</p>@endif</div>
                                @if ($m->role !== 'member')<span class="shrink-0 whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-extrabold {{ $m->role === 'owner' ? 'bg-amber-100 text-amber-900 dark:bg-amber-950/60 dark:text-amber-100' : 'bg-violet-100 text-violet-900 dark:bg-violet-950/60 dark:text-violet-100' }}">{{ __('forumwright::groups.'.$m->role) }}</span>
                                @elseif ($m->created_at && $m->created_at->gt(now()->subWeek()))<span class="shrink-0 rounded-full bg-sky-100 px-2.5 py-0.5 text-xs font-extrabold text-sky-900 dark:bg-sky-950/60 dark:text-sky-100">{{ __('forumwright::groups.new_here') }}</span>@endif
                                @if ($canModerate)@include('forumwright::groups.partials.person-menu')@endif
                            </li>
                        @endif
                    @empty
                        <li class="py-6 text-center text-fw-muted">{{ __('forumwright::groups.members_none') }}</li>
                    @endforelse
                </ul>
                @if ($members->nextPageUrl())<div class="border-t border-fw-line p-3 text-center"><a href="{{ $members->nextPageUrl() }}" class="fw-btn fw-btn-ghost">{{ __('forumwright::ui.older') }}</a></div>@endif
            </div>
        @elseif ($tab === 'about')
            <div class="mt-3 flex flex-wrap items-start gap-5">
                <section class="fw-card min-w-0 flex-[999_1_34rem] p-5 sm:p-6">
                    <h2 class="text-xl font-bold text-fw-text">{{ __('forumwright::groups.about') }}</h2>
                    <p class="mt-2.5 whitespace-pre-line break-words text-base leading-relaxed text-fw-text">{{ $group->about ?: $group->tagline }}</p>
                    <h2 class="mt-6 text-lg font-bold text-fw-text">{{ __('forumwright::groups.rules_title') }}</h2>
                    @if ($group->ruleList() === [])
                        <p class="mt-2 text-fw-muted">{{ __('forumwright::groups.rules_none') }}</p>
                    @else
                        <ol class="mt-2.5 flex flex-col gap-2.5">
                            @foreach ($group->ruleList() as $i => $rule)
                                <li class="flex gap-3 text-fw-text"><span class="grid size-7 shrink-0 place-items-center rounded-full bg-fw-accent-soft font-extrabold text-fw-text">{{ $i + 1 }}</span><span class="pt-0.5">{{ $rule }}</span></li>
                            @endforeach
                        </ol>
                    @endif
                </section>
                @include('forumwright::groups.partials.sidebar')
            </div>
        @elseif (isset($added[$tab]))
            @php $theirs = app(\Forumwright\Groups\Tabs::class)->draw($tab, $group, $viewer)->toHtml(); @endphp
            <div class="mt-3">@if (trim($theirs) !== ''){!! $theirs !!}@else<div class="fw-card p-8 text-center text-fw-muted">{{ __('forumwright::groups.tab_failed') }}</div>@endif</div>
        @elseif ($tab === 'manage')
            <div class="mt-3"><livewire:forumwright.group-manage :group="$group" :key="'manage-'.$group->id" /></div>
        @endif
        @if ($mayInvite)<livewire:forumwright.group-invite :group="$group" :key="'invite-'.$group->id" />@endif
    </div>
@endsection
