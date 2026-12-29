{{-- The page editor. Everything in it is drawn by resources/js/page-editor.js from $boot; the page in the middle is its own frame. --}}
@php
    $theme = app(\Forumwright\Settings\Theme::class);
    $locale = str_replace('_', '-', app()->getLocale());
    $rtl = in_array(strtok($locale, '-'), ['ar', 'he', 'fa', 'ur', 'ps', 'dv', 'yi'], true);
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}" @if ($theme->forcedScheme()) data-theme="{{ $theme->forcedScheme() }}" @endif data-fw-ok="{{ __('forumwright::ui.dialog_ok') }}" data-fw-cancel="{{ __('forumwright::ui.dialog_cancel') }}" data-fw-sure="{{ __('forumwright::ui.dialog_sure') }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $page->title }} · {{ __('forumwright::pages.ed.editor') }}</title>
    <link rel="icon" href="{{ $theme->icon(32) }}" sizes="32x32">
    @vite(['resources/css/app.css', 'resources/css/pages.css', 'resources/css/pages-more.css', 'resources/css/page-editor.css', 'resources/js/page-editor.js'])
    {{ $theme->fonts() }}
    @if ($themeCss = $theme->css())<style id="fw-theme">{!! $themeCss !!}</style>@endif
</head>
<body>
    <noscript><p style="padding:2rem">{{ __('forumwright::pages.ed.needs_js') }}</p></noscript>
    <div class="pe" id="pe"></div>
    <script type="application/json" id="pe-boot">{!! json_encode($boot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) !!}</script>
</body>
</html>
