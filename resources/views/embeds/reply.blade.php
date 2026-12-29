{{-- One reply, as somebody's words. --}}
@php
    $who = $reply->author?->display_name ?? __('forumwright::members.deleted_member');
    $in = __('forumwright::embeds.replied_in', ['title' => \Illuminate\Support\Str::limit($post->title ?: \Forumwright\Content\RichText::plain($post->body), 90)]);
    $words = \Forumwright\Content\RichText::plain($reply->body);
@endphp
@if ($small)
@include('forumwright::embeds.row', ['from' => $who, 'title' => \Illuminate\Support\Str::limit($words, 120), 'more' => $in])
@else
<a href="{{ $url }}" class="fw-embed"><span class="fw-embed-in"><span class="fw-embed-text"><span class="fw-embed-who">@if ($reply->author)@include('forumwright::partials.avatar', ['user' => $reply->author, 'size' => 44])@endif<span><b>{{ $who }}</b><span class="fw-embed-from">{{ $in }}</span></span></span><span class="fw-embed-said" dir="auto">{{ \Illuminate\Support\Str::limit($words, 320) }}</span><span class="fw-embed-facts"><span><svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 15 6-6 6 6"/></svg>{{ number_format($reply->score) }}</span><span>{{ $reply->created_at?->diffForHumans() }}</span></span></span></span></a>
@endif
