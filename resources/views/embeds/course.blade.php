@php
    // Dark enough for our light words on it, whatever color was picked.
    $color = \Forumwright\Settings\Theme::readableOn($course->color, '#c9d5f3');
    $from = $course->creator ? __('forumwright::embeds.course_by', ['name' => $course->creator->display_name]) : __('forumwright::embeds.course');
    $all = $course->lessons_count;
    $lessons = trans_choice('forumwright::embeds.lessons', $all, ['count' => number_format($all)]);
    $minutes = $course->minutes_total;
    $so = $done === null ? null : ($all > 0 && $done >= $all ? __('forumwright::embeds.finished_all') : __('forumwright::embeds.finished', ['done' => $done, 'all' => $all]));
@endphp
@if ($small)
@include('forumwright::embeds.row', ['from' => $from, 'title' => $course->title, 'more' => $so ?? $lessons, 'picture' => $course->coverUrl(), 'wide' => true, 'letter' => mb_strtoupper(mb_substr($course->title, 0, 1)), 'color' => $color])
@else
<a href="{{ $url }}" class="fw-embed is-dark" style="--k: {{ $color }}"><span class="fw-embed-text"><span class="fw-embed-from"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 4h11a3 3 0 0 1 3 3v13H8a3 3 0 0 1-3-3zM5 17a3 3 0 0 1 3-3h11"/></svg><bdi>{{ $from }}</bdi></span><span class="fw-embed-title" dir="auto">{{ $course->title }}</span>@if ($course->pitch)<span class="fw-embed-more" dir="auto">{{ $course->pitch }}</span>@endif<span class="fw-embed-facts"><span>{{ trans_choice('forumwright::embeds.modules', $course->modules_count, ['count' => number_format($course->modules_count)]) }}</span><span>{{ $lessons }}</span>@if ($minutes > 0)<span>{{ $minutes >= 60 ? __('forumwright::embeds.length', ['hours' => intdiv($minutes, 60), 'minutes' => $minutes % 60]) : __('forumwright::embeds.length_short', ['minutes' => $minutes]) }}</span>@endif</span>@if ($so !== null)<span class="fw-embed-bar" aria-hidden="true"><i style="inline-size: {{ $all > 0 ? round($done / $all * 100) : 0 }}%"></i></span><span class="fw-embed-so">{{ $so }}</span>@endif</span></a>
@endif
