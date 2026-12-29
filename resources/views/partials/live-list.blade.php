{{-- "3 new posts · show" above a list, when new ones arrive while it's being read (first page only).
    Counted from the newest post there is: on Hot or by last reply it may well be further down than this page. --}}
@if ($on && $posts->isNotEmpty() && (! method_exists($posts, 'onFirstPage') || $posts->onFirstPage()))
    <div class="sticky top-2 z-20 flex justify-center" data-fw-live-list="{{ $list }}" data-private="{{ ($private ?? app(\Forumwright\Door\Door::class)->closed()) ? '1' : '0' }}" data-since="{{ \Forumwright\Models\Post::query()->max('id') }}" data-at="{{ now()->getTimestamp() }}"
         data-one="{{ trans_choice('forumwright::ui.live_new_posts', 1, ['count' => '{n}']) }}" data-other="{{ trans_choice('forumwright::ui.live_new_posts', 2, ['count' => '{n}']) }}">
        <button type="button" hidden class="fw-live-pill" aria-live="polite"></button>
    </div>
@endif
