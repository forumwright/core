@php
    $from = app(\Forumwright\Settings\Settings::class)->get('kb.name') ?: __('forumwright::knowledge.name');
    $from .= $section ? ' · '.$section->name : '';
    $about = $article->summary ?: \Illuminate\Support\Str::limit(\Forumwright\Content\ArticleText::plain((string) $article->body), 220);
@endphp
@if ($small)
@include('forumwright::embeds.row', ['title' => $article->title, 'more' => $about, 'wide' => true])
@else
<a href="{{ $url }}" class="fw-embed {{ $picture ? 'is-wide' : '' }}"><span class="fw-embed-in">@if ($picture)<img class="fw-embed-pic" src="{{ $picture }}" alt="" loading="lazy" decoding="async">@endif<span class="fw-embed-text"><span class="fw-embed-from"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 4h11a3 3 0 0 1 3 3v13H8a3 3 0 0 1-3-3zM5 17a3 3 0 0 1 3-3h11"/></svg><bdi>{{ $from }}</bdi></span><span class="fw-embed-title" dir="auto">{{ $article->title }}</span><span class="fw-embed-more" dir="auto">{{ $about }}</span><span class="fw-embed-facts">@if ($article->minutes)<span>{{ trans_choice('forumwright::embeds.minutes', $article->minutes, ['count' => $article->minutes]) }}</span>@endif<span>{{ __('forumwright::embeds.updated', ['when' => \Forumwright\Models\KbArticle::ago($article->changed_at ?? $article->published_at)]) }}</span></span></span></span></a>
@endif
