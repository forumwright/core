@php $from = app(\Forumwright\Settings\Settings::class)->get('site.name', config('app.name')); @endphp
@if ($small)
@include('forumwright::embeds.row', ['title' => $page->title, 'more' => (string) $page->description, 'wide' => true])
@else
<a href="{{ $url }}" class="fw-embed {{ $picture ? 'is-wide' : '' }}"><span class="fw-embed-in">@if ($picture)<img class="fw-embed-pic" src="{{ $picture }}" alt="" loading="lazy" decoding="async">@endif<span class="fw-embed-text"><span class="fw-embed-from"><bdi>{{ $from }}</bdi></span><span class="fw-embed-title" dir="auto">{{ $page->title }}</span>@if ($page->description)<span class="fw-embed-more" dir="auto">{{ $page->description }}</span>@endif</span></span></a>
@endif
