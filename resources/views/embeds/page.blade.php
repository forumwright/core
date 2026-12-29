{{-- A page on another site, drawn by us from what it says about itself. The picture is our own copy: nobody's browser asks the
     other site for anything. No white space around it, or it would stand in the post. --}}
@php
    $picture = \Forumwright\Links\LinkPreviews::imageUrl($page);
    $wide = $picture !== null && $page->image_width >= 480 && $page->image_width >= $page->image_height * 1.4;
    // "Roadmap – Forumwright" under "Forumwright" says it twice.
    $site = preg_quote((string) $page->site_name, '~');
    $title = trim((string) preg_replace('~^'.$site.'\s*[-–—|:·]\s+|\s+[-–—|:·]\s*'.$site.'$~iu', '', (string) $page->title)) ?: $page->title;
    // Whoever writes numbers for a card writes its words too.
    $said = $page->numbers === null ? null : json_decode($page->numbers, true);
    $title = $said['title'] ?? $title;
    $about = $said['about'] ?? $page->description;
    if ($said !== null && $small && $said['numbers'] !== []) {
        $about = implode(' · ', array_map(fn (array $n): string => $n['label'].' '.\Illuminate\Support\Number::format($n['value'], maxPrecision: 2), $said['numbers']));
    }
@endphp
@if ($said !== null && ! $small)
@include('forumwright::embeds.numbers')
@else
<a href="{{ $page->url }}" rel="nofollow ugc noopener noreferrer" target="_blank" class="fw-embed {{ $small ? 'is-small' : '' }} {{ $wide ? 'is-wide' : '' }}"><span class="fw-embed-in">@if ($picture)<img class="fw-embed-pic" src="{{ $picture }}" alt="" width="{{ $page->image_width }}" height="{{ $page->image_height }}" loading="lazy" decoding="async">@endif<span class="fw-embed-text">@include('forumwright::embeds.source')<span class="fw-embed-title" dir="auto">{{ $title }}</span>@if ($about)<span class="fw-embed-more" dir="auto">{{ $about }}</span>@endif</span></span></a>
@endif
