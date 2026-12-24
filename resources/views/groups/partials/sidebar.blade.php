<aside class="flex min-w-0 flex-[1_1_18rem] flex-col gap-3.5 lg:max-w-[22rem]">
    <section class="fw-card p-4">
        <h2 class="font-bold text-fw-text">{{ __('forumwright::groups.about') }}</h2>
        <p class="mt-2 line-clamp-6 whitespace-pre-line break-words leading-relaxed text-fw-text">{{ $group->about ?: ($group->tagline ?: '—') }}</p>
        <dl class="mt-3 grid grid-cols-2 gap-2 text-center">
            <div class="rounded-xl bg-fw-bg p-2"><dt class="text-xs text-fw-muted">{{ __('forumwright::groups.members_label') }}</dt><dd class="text-lg font-extrabold text-fw-text">{{ number_format($group->members_count) }}</dd></div>
            <div class="rounded-xl bg-fw-bg p-2"><dt class="text-xs text-fw-muted">{{ __('forumwright::groups.posts_label') }}</dt><dd class="text-lg font-extrabold text-fw-text">{{ number_format($group->posts_count) }}</dd></div>
        </dl>
        @if ($group->ruleList() !== [])
            <h3 class="mt-3.5 text-sm font-bold text-fw-text">{{ __('forumwright::groups.rules_title') }}</h3>
            <ol class="mt-1.5 list-decimal ps-5 text-sm leading-relaxed text-fw-text">@foreach (array_slice($group->ruleList(), 0, 5) as $rule)<li>{{ $rule }}</li>@endforeach</ol>
        @endif
        <p class="mt-3 text-xs text-fw-muted">{{ __('forumwright::groups.started', ['date' => $group->created_at?->isoFormat('MMMM YYYY')]) }}</p>
    </section>
    @if ($moderators->isNotEmpty())
        <section class="fw-card p-4">
            <h2 class="mb-2.5 font-bold text-fw-text">{{ __('forumwright::groups.moderators') }}</h2>
            <ul class="flex flex-col gap-2.5">
                @foreach ($moderators as $m)
                    @if ($m->user)
                        <li class="flex min-w-0 items-center gap-2.5">@include('forumwright::partials.avatar', ['user' => $m->user, 'size' => 34])<span class="min-w-0">{{ \Forumwright\View\Names::open($m->user) }}<a href="{{ route('forumwright.profile', $m->user->handle) }}" class="block truncate font-semibold text-fw-text no-underline transition-colors hover:text-fw-accent">{{ $m->user->display_name }}</a>{{ \Forumwright\View\Names::beside($m->user) }}<span class="text-[13px] text-fw-muted">{{ __('forumwright::groups.'.$m->role) }}</span></span></li>
                    @endif
                @endforeach
            </ul>
        </section>
    @endif
</aside>
