{{-- A link preview under a post or reply. The picture is our own copy; the link goes out like any outside link. --}}
@php
    $lp = app(\Forumwright\Links\LinkPreviews::class)->card($body);
    $pic = $lp ? \Forumwright\Links\LinkPreviews::imageUrl($lp) : null;
    $wide = $pic && $lp->image_width >= 480 && $lp->image_width >= $lp->image_height * 1.4;
@endphp
@if ($lp)
    <a href="{{ $lp->url }}" rel="nofollow ugc noopener noreferrer" target="_blank" class="fw-link-card {{ $wide ? 'is-wide' : '' }}">
        @if ($pic)<img src="{{ $pic }}" alt="" width="{{ $lp->image_width }}" height="{{ $lp->image_height }}" loading="lazy" decoding="async">@endif
        <span class="fw-link-card-text">
            <span class="fw-link-card-site"><svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7"/><path d="M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7"/></svg>{{ $lp->site_name }}</span>
            <span class="fw-link-card-title">{{ $lp->title }}</span>
            @if ($lp->description)<span class="fw-link-card-desc">{{ $lp->description }}</span>@endif
        </span>
    </a>
@endif
