{{-- Waiting for an answer: real unanswered questions from the last two weeks, the longest-waiting first. --}}
<section class="fw-card p-4" aria-labelledby="waiting">
    <h2 id="waiting" class="font-bold text-fw-text">{{ __('forumwright::activity.waiting') }}</h2>
    <ul class="mt-3 grid gap-2.5">
        @foreach ($waiting as $p)
            @php $age = \Forumwright\Activity\Pulse::age($p->created_at); @endphp
            <li class="flex min-w-0 items-baseline gap-2.5 text-sm">
                <span class="shrink-0 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-bold text-amber-900 dark:bg-amber-950/60 dark:text-amber-100" title="{{ __('forumwright::activity.waiting_label', ['age' => $age]) }}">{{ $age }}</span>
                <a href="{{ $p->url() }}" class="min-w-0 font-semibold text-fw-text no-underline hover:text-fw-accent">{{ $p->title }}</a>
            </li>
        @endforeach
    </ul>
</section>
