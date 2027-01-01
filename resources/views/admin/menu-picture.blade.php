{{-- The menu builder's picture: the real header over a sketch of a page, or the real footer. The builder opens its groups, and keeps its links from leading anywhere. --}}
@php
    $locale = str_replace('_', '-', app()->getLocale());
    $theme = app(\Forumwright\Settings\Theme::class);
    $themeValues = $theme->values();
    $scheme = in_array($dark, ['light', 'dark'], true) ? $dark : $theme->forcedScheme();
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ in_array(strtok($locale, '-'), ['ar', 'he', 'fa', 'ur', 'ps', 'dv', 'yi'], true) ? 'rtl' : 'ltr' }}" @if ($scheme) data-theme="{{ $scheme }}" @endif data-fw-header="{{ $themeValues['header'] }}" @if ($theme->headerTone()) data-fw-header-tone="{{ $theme->headerTone() }}" @endif data-fw-corners="{{ $themeValues['corners'] }}" data-fw-font="{{ $themeValues['font'] }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $siteName }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    {{ $theme->fonts() }}
    @if ($themeCss = $theme->css())<style id="fw-theme">{!! $themeCss !!}</style>@endif
    <style>
        body { overflow: hidden; }
        /* what isn't live yet */
        .fwm-fresh.fwm-fresh { border-radius: 8px; background: var(--fw-accent-soft); color: var(--fw-accent); font-weight: 700; box-shadow: 0 0 0 3px var(--fw-accent-soft); }
        .fwm-page { min-height: 900px; background: var(--fw-bg); }
        .fwm-page > div { padding: 34px max(24px, calc((100% - 1152px) / 2)) 60px; background: radial-gradient(70% 160% at 8% 0, #3554a4 0, transparent 60%), radial-gradient(50% 150% at 92% 20%, #57483d 0, transparent 60%), linear-gradient(120deg, #131c30, #241d33); color: #fff; }
        .fwm-page b { display: block; font-size: 32px; font-weight: 750; letter-spacing: -.02em; }
        .fwm-page i { display: block; block-size: 12px; margin-block-start: 14px; border-radius: 99px; background: rgb(255 255 255 / .28); inline-size: min(420px, 80%); }
    </style>
</head>
<body class="antialiased">
    @if ($which === 'footer')
        @include('forumwright::partials.footer')
    @else
        @include('forumwright::partials.header')
        <main class="fwm-page" aria-hidden="true"><div><b>{{ __('forumwright::discussions.discussions') }}</b><i></i></div></main>
    @endif
</body>
</html>
