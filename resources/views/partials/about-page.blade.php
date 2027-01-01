{{-- What a page says about itself: to the browser's tab, to search engines and to whoever shows its link. --}}
@php
    $pageTitle = isset($title) && $title !== '' ? $title.(empty($titleAsIs) ? ' · '.$siteName : '') : $siteName;
    $pageDescription = isset($description) && $description !== '' ? \Illuminate\Support\Str::limit(preg_replace('/\s+/u', ' ', empty($descriptionAsIs) ? strip_tags((string) $description) : (string) $description), empty($descriptionAsIs) ? 160 : 200) : null;
    // One address per page for search engines: what the page says it is, or this URL without its query.
    $pageCanonical = $canonical ?? url()->current();
@endphp
<title>{{ $pageTitle }}</title>
<link rel="canonical" href="{{ $pageCanonical }}">
@if ($pageDescription)<meta name="description" content="{{ $pageDescription }}">@endif
@if (! empty($noindex) || ! config('forumwright.indexing'))<meta name="robots" content="noindex, nofollow">@endif
<meta property="og:site_name" content="{{ $siteName }}">
<meta property="og:title" content="{{ isset($title) && $title !== '' ? $title : $siteName }}">
<meta property="og:url" content="{{ $pageCanonical }}">
<meta property="og:type" content="{{ $ogType ?? 'website' }}">
@if ($pageDescription)<meta property="og:description" content="{{ $pageDescription }}">@endif
@php $shareImage = isset($ogImage) && is_string($ogImage) && $ogImage !== '' ? $ogImage : app(\Forumwright\Settings\ShareImage::class)->url(); @endphp
<meta property="og:image" content="{{ $shareImage }}">
@php $ogSize = $ogSize ?? (isset($ogImage) ? null : [\Forumwright\Settings\ShareImage::WIDTH, \Forumwright\Settings\ShareImage::HEIGHT]); @endphp
@if ($ogSize)<meta property="og:image:width" content="{{ $ogSize[0] }}"><meta property="og:image:height" content="{{ $ogSize[1] }}">@endif
<meta property="og:image:alt" content="{{ ! empty($ogAlt) ? $ogAlt : $siteName }}">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:image" content="{{ $shareImage }}">
