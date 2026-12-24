{{-- What they've been doing, newest first: discussions, replies and groups, only what the viewer may open. Plain links, no JavaScript. --}}
@php
    $icons = [
        'discussion' => '<path d="M21 12a8 8 0 0 1-8 8H4l2-3.2A8 8 0 1 1 21 12z"/>',
        'reply' => '<path d="M9 7 4 12l5 5"/><path d="M4 12h9a7 7 0 0 1 7 7"/>',
        'group' => '<path d="M4 5h16v11H9l-5 4z"/><path d="M8 9h8M8 12.5h5"/>',
        'joined' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0M19 8v6M16 11h6"/>',
    ];
    $first = $user->display_name;
@endphp
<section id="activity" class="mt-5 fw-card scroll-mt-20 p-5 sm:p-6" aria-labelledby="activity-title">
    <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-3">
        <h2 id="activity-title" class="text-lg font-bold text-fw-text">{{ __('forumwright::members.activity') }}</h2>
        <nav data-fw-scroll-hint aria-label="{{ __('forumwright::members.activity_show') }}" class="-mx-1 flex max-w-full gap-1.5 overflow-x-auto px-1 py-1">
            @foreach (\Forumwright\Profiles\Timeline::SHOWS as $s)
                <a href="{{ route('forumwright.profile', ['handle' => $user->handle] + ($s === 'all' ? [] : ['show' => $s])) }}#activity" @if ($s === $show) aria-current="true" @endif rel="nofollow" class="fw-pill">{{ __('forumwright::members.activity_'.$s) }}</a>
            @endforeach
        </nav>
    </div>
    @if ($activity['items'] === [])
        <p class="mt-3 text-fw-muted">{{ $isSelf ? __('forumwright::members.activity_none_you') : __('forumwright::members.activity_none', ['name' => $first]) }}</p>
    @else
        <ol class="fw-timeline mt-4">
            @foreach ($activity['items'] as $a)
                <li>
                    <span class="fw-timeline-icon is-{{ $a['kind'] }}" aria-hidden="true"><svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">{!! $icons[$a['kind']] !!}</svg></span>
                    <div class="min-w-0 flex-1">
                        <p class="flex flex-wrap items-center gap-x-2.5 text-sm leading-6 text-fw-muted {{ $a['title'] === null ? 'pt-1.5' : '' }}">
                            <span class="min-w-0 break-words">{!! __('forumwright::members.'.$a['line'], ['place' => '<a href="'.e($a['place'][1]).'" class="font-semibold text-fw-text no-underline transition-colors hover:text-fw-accent">'.e($a['place'][0]).'</a>']) !!}</span>
                            <time datetime="{{ $a['at']->toIso8601String() }}">{{ $a['at']->diffForHumans() }}</time>
                            @if ($isSelf && ! $a['open'])<span class="inline-flex items-center gap-1 rounded-full bg-fw-bg px-2 text-xs font-semibold"><svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2.5"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>{{ __('forumwright::members.activity_not_everyone') }}</span>@endif
                        </p>
                        @if ($a['title'] !== null)
                            @if ($a['fold'] !== null)<details class="fw-fold fw-fold-reply"><summary class="fw-fold-summary">{{ __('forumwright::members.mute_folded_word', ['word' => $a['fold']]) }}</summary>@endif
                            <div class="flex items-start gap-4">
                                <div class="min-w-0 flex-1">
                                    <h3 class="text-base leading-snug font-bold break-words"><a href="{{ $a['url'] }}" class="text-fw-text no-underline transition-colors hover:text-fw-accent">{{ $a['title'] }}</a></h3>
                                    @if ($a['excerpt'] !== '')<p class="mt-1 line-clamp-2 leading-relaxed break-words text-fw-muted">{{ $a['excerpt'] }}</p>@endif
                                    @if ($a['best'] || $a['score'] > 0 || ($a['replies'] ?? 0) > 0)
                                        <p class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-[13px] font-semibold text-fw-muted">
                                            @if ($a['best'])<span class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-bold text-emerald-900 dark:bg-emerald-950/60 dark:text-emerald-100">{{ __('forumwright::members.activity_best') }}</span>@endif
                                            @if ($a['score'] > 0)<span>{{ trans_choice('forumwright::members.activity_votes', $a['score'], ['count' => number_format($a['score'])]) }}</span>@endif
                                            @if (($a['replies'] ?? 0) > 0)<span>{{ trans_choice('forumwright::groups.replies', $a['replies'], ['count' => number_format($a['replies'])]) }}</span>@endif
                                        </p>
                                    @endif
                                </div>
                                @if ($a['image'])<a href="{{ $a['url'] }}" tabindex="-1" aria-hidden="true" class="shrink-0"><img src="{{ $a['image'] }}" alt="" width="84" height="64" loading="lazy" decoding="async" class="h-16 w-[84px] rounded-xl bg-fw-bg object-cover"></a>@endif
                            </div>
                            @if ($a['fold'] !== null)</details>@endif
                        @endif
                    </div>
                </li>
            @endforeach
        </ol>
    @endif
    @if ($activity['next'] !== null || $paged)
        <p class="mt-4 flex flex-wrap gap-2">
            @if ($paged)<a href="{{ route('forumwright.profile', array_filter(['handle' => $user->handle, 'show' => $show === 'all' ? null : $show])) }}#activity" class="fw-btn fw-btn-quiet no-underline">{{ __('forumwright::members.activity_newest') }}</a>@endif
            @if ($activity['next'] !== null)<a href="{{ route('forumwright.profile', array_filter(['handle' => $user->handle, 'show' => $show === 'all' ? null : $show, 'before' => $activity['next']])) }}#activity" rel="nofollow" class="fw-btn fw-btn-quiet no-underline">{{ __('forumwright::members.activity_older') }}</a>@endif
        </p>
    @endif
    <x-forumwright::slot name="profile.after" :user="$user" />
</section>
