{{-- The group's link and how it's doing: $link, $on, $url (null when this site's key can't read it). --}}
<div class="fw-gi-stat">
    <span class="fw-gi-ring" style="--p: {{ $link->max_uses === null ? ($link->uses > 0 ? 100 : 0) : min(100, (int) round($link->uses / $link->max_uses * 100)) }}%" aria-hidden="true"><b>{{ number_format($link->uses) }}</b></span>
    <div class="min-w-0">
        <span class="fw-gi-live {{ $on ? '' : 'is-over' }}">{{ __('forumwright::groups.link_'.($on ? 'on' : 'over')) }}</span>
        <p>{{ $link->max_uses === null || $link->uses > $link->max_uses ? trans_choice('forumwright::groups.link_joined', $link->uses, ['count' => number_format($link->uses)]) : __('forumwright::groups.link_joined_of', ['count' => number_format($link->uses), 'max' => number_format($link->max_uses)]) }}<br>
        @php $ends = \Forumwright\Members\Zones::reader($link->ends_at); @endphp
        {{ $link->isFull() ? trans_choice('forumwright::groups.link_full', $link->max_uses, ['count' => number_format($link->max_uses)]) : ($ends->isFuture() ? trans_choice('forumwright::groups.link_ends', $days = (int) ceil(now()->diffInDays($link->ends_at)), ['date' => $ends->isoFormat('LL'), 'count' => $days]) : __('forumwright::groups.link_ended', ['date' => $ends->isoFormat('LL')])) }}</p>
    </div>
</div>
@if ($url === null)
    <p class="fw-mail-note mt-3 rounded-2xl p-4">{{ __('forumwright::groups.link_unreadable') }}</p>
@elseif ($on)
    <div class="mt-3">
        <span class="fw-gi-lab" id="gi-url-{{ $at }}">{{ __('forumwright::groups.link_send') }}</span>
        <div class="fw-gi-link" x-data="{ done: false }"><bdi dir="ltr" x-ref="url" aria-labelledby="gi-url-{{ $at }}">{{ $url }}</bdi>
            <button type="button" class="fw-btn fw-btn-primary" x-on:click="navigator.clipboard?.writeText($refs.url.textContent).then(() => { done = true; setTimeout(() => { done = false }, 2500) }) ?? getSelection().selectAllChildren($refs.url)"><span x-text="done ? @js(__('forumwright::groups.link_copied')) : @js(__('forumwright::groups.link_copy'))">{{ __('forumwright::groups.link_copy') }}</span></button>
            <span class="sr-only" role="status" x-text="done ? @js(__('forumwright::groups.link_copied')) : ''"></span></div>
    </div>
@endif
