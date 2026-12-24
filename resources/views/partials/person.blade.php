<li class="flex min-w-0 items-center gap-3 py-3">
    @include('forumwright::partials.avatar', ['user' => $person, 'size' => 44])
    <div class="min-w-0 flex-1">
        {{ \Forumwright\View\Names::open($person) }}<a href="{{ route('forumwright.profile', $person->handle) }}" class="block truncate font-semibold text-fw-text no-underline transition-colors hover:text-fw-accent">{{ $person->display_name }}</a>{{ \Forumwright\View\Names::beside($person) }}
        <p class="truncate text-sm fw-muted"><bdi dir="ltr">{{ '@'.$person->handle }}</bdi>@if (! empty($person->bio)) · {{ $person->bio }}@endif</p>
    </div>
    <span class="shrink-0 text-sm fw-muted">{{ trans_choice('forumwright::members.followers_count', $person->followers_count, ['count' => number_format($person->followers_count)]) }}</span>
</li>
