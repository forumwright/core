{{-- A built page on an address of its own (AnswerOwnAddress): the same header, page and footer, and nothing that needs a session or lives only in
     the community: no form token, live check, installed app or chat, nothing extensions add to every page (they have own.head, own.footer and own.footer.line), and no script in the page itself. --}}
@php
    $theme = app(\Forumwright\Settings\Theme::class);
    $themeValues = $theme->values();
    $locale = str_replace('_', '-', app()->getLocale());
    $scheme = \Forumwright\Pages\Look::scheme($look) ?? $theme->forcedScheme();
    $face = $look['face'] ?? null;
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ in_array(strtok($locale, '-'), ['ar', 'he', 'fa', 'ur', 'ps', 'dv', 'yi'], true) ? 'rtl' : 'ltr' }}" @if ($scheme) data-theme="{{ $scheme }}" @endif data-fw-header="{{ $themeValues['header'] }}" @if ($theme->headerTone()) data-fw-header-tone="{{ $theme->headerTone() }}" @endif data-fw-corners="{{ $themeValues['corners'] }}" data-fw-font="{{ $themeValues['font'] }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @include('forumwright::partials.about-page')
    @unless ($themeValues['icon'])<link rel="icon" href="{{ asset('brand/favicon.svg') }}" type="image/svg+xml">@endunless
    <link rel="icon" href="{{ $theme->icon(32) }}" sizes="32x32">
    <link rel="apple-touch-icon" href="{{ $theme->icon(180) }}">
    <meta name="theme-color" content="{{ $theme->themeColor(false) }}" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="{{ $theme->themeColor(true) }}" media="(prefers-color-scheme: dark)">
    @if ($asks)<meta name="fw-here" content="{{ route('forumwright.here') }}"><script src="{{ \Illuminate\Support\Facades\Vite::asset('resources/js/here-first.js') }}"></script>@endif
    @isset($face){{ \Forumwright\Settings\Theme::fontFaces(\Forumwright\Pages\Look::FACES[$face]) }}@endisset
    @if ($fonts !== []){{ \Forumwright\Settings\Theme::fontFaces(...$fonts) }}@endif
    @vite(['resources/css/app.css', 'resources/js/app.js', ...\Forumwright\Pages\Renderer::files($html)])
    @if ($jsonLd)<script type="application/ld+json">{!! json_encode($jsonLd, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>@endif
    {{ $theme->fonts() }}
    {{-- "Join" for visitors, a way in for members (PageController puts it beside; one in a row is enough). here.js knows who it is. --}}
    <style>.fw-asking .pb-guests { visibility: hidden; } .fw-member .pb .pb-guests, :root:not(.fw-member) .pb .pb-members, .pb.pb .pb-members ~ .pb-members { display: none; }</style>
    <style>{!! $theme->css() !!}{!! \Forumwright\Pages\Look::css($look).$tuned !!}</style>
    <x-forumwright::slot name="own.head" />
</head>
<body class="min-h-screen antialiased{{ ! empty($look['over']) ? ' pb-over' : '' }}" data-fw-app="off" data-fw-open-picture="{{ __('forumwright::ui.open_picture') }}" data-fw-viewer="{{ json_encode(__('forumwright::ui.viewer', ['n' => '{n}', 'total' => '{total}', 'name' => '{name}']), JSON_UNESCAPED_UNICODE) }}" data-fw-close="{{ __('forumwright::ui.close') }}">
    <a href="#main" class="fw-hp focus:static focus:inline-block focus:p-2">{{ __('forumwright::ui.skip') }}</a>
    @include($outside ? 'forumwright::door.header' : 'forumwright::partials.header', ['viewer' => null, 'unread' => 0, 'bell' => 0, 'alive' => false])
    <main id="main">
        @unless (str_contains($html, '<h1'))<h1 class="sr-only">{{ $heading }}</h1>@endunless
        <div class="pb{{ $face !== null ? ' pb-face-'.$face : '' }}{{ isset($look['bar']) ? ' has-bar' : '' }}">{!! \Forumwright\Pages\Pictures::always($html, $scheme) !!}</div>
    </main>
    @include('forumwright::partials.footer')
</body>
</html>
