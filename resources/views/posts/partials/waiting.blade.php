{{-- For who may decide: replies in this discussion that nobody has approved yet. $waits: ModQueue::inThread(). --}}
@if ($waits !== null)
    <p class="flex flex-wrap items-center gap-x-4 gap-y-1 rounded-2xl bg-amber-50 px-4 py-2 text-amber-900 dark:bg-amber-950/40 dark:text-amber-100">
        <strong class="py-1.5">{{ $waits['via'] === null ? trans_choice('forumwright::moderation.waits_here', $waits['n']) : trans_choice('forumwright::moderation.waits_here_from', $waits['n'], ['network' => \Forumwright\Networks\Networks::name($waits['via'])]) }}</strong>
        <span class="flex flex-wrap gap-x-4"><a class="inline-flex min-h-11 items-center font-semibold text-amber-900 underline dark:text-amber-100" href="{{ $post->url() }}?reply={{ $waits['first'] }}#r{{ $waits['first'] }}">{{ trans_choice('forumwright::moderation.waits_see', $waits['n']) }}</a>
        <a class="inline-flex min-h-11 items-center font-semibold text-amber-900 underline dark:text-amber-100" href="{{ route('forumwright.moderation') }}">{{ __('forumwright::moderation.waits_decide') }}</a></span>
    </p>
@endif
