{{-- A discussion, or a post in a group. A solved one brings its answer along. --}}
@php
    $tag = $post->isDiscussion() ? $post->primaryTag() : null;
    $place = $tag->name ?? $post->group?->name ?? '';
    $words = \Forumwright\Content\RichText::plain($post->body);
    $title = $post->title ?: \Illuminate\Support\Str::limit($words, 90);
    $picture = $post->images->first();
    $picture = $picture === null ? null : $post->imageUrl($picture->id);
    $author = $post->author?->display_name ?? __('forumwright::members.deleted_member');
    $replies = trans_choice('forumwright::groups.replies', $post->replies_count, ['count' => number_format($post->replies_count)]);
@endphp
@if ($small)
@include('forumwright::embeds.row', ['from' => $answer ? __('forumwright::groups.solved').' · '.$place : $place, 'more' => $author.' · '.$replies, 'letter' => $answer ? '✓' : null, 'color' => '#15803d'])
@else
<a href="{{ $url }}" class="fw-embed {{ $picture ? 'is-wide' : '' }}"><span class="fw-embed-in">@if ($picture)<img class="fw-embed-pic" src="{{ $picture }}" alt="" loading="lazy" decoding="async">@endif<span class="fw-embed-text"><span class="fw-embed-chips">@if ($live > 0)<span class="fw-embed-chip is-live">LIVE</span>@endif @if ($post->solved_reply_id)<span class="fw-embed-chip is-ok">{{ __('forumwright::groups.solved') }}</span>@endif<span class="fw-embed-chip"><bdi>{{ $place }}</bdi></span></span><span class="fw-embed-title" dir="auto">{{ $title }}</span>@if ($answer)<span class="fw-embed-answer" dir="auto"><b>{{ $answer->author ? __('forumwright::embeds.answer', ['name' => $answer->author->firstName()]) : __('forumwright::embeds.the_answer') }}</b> {{ \Illuminate\Support\Str::limit(\Forumwright\Content\RichText::plain($answer->body), 220) }}</span>@elseif ($post->title && $words !== '')<span class="fw-embed-more" dir="auto">{{ \Illuminate\Support\Str::limit($words, 220) }}</span>@endif<span class="fw-embed-facts">@include('forumwright::embeds.faces')<span>{{ $author }}</span><span><svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 15 6-6 6 6"/></svg>{{ number_format($post->score) }}</span><span><svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><path d="M4 5h16v11H8l-4 4z"/></svg>{{ $live > 0 ? trans_choice('forumwright::embeds.live', $live, ['count' => number_format($live)]) : $replies }}</span></span></span></span></a>
@endif
