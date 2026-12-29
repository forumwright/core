{{-- What somebody meets who isn't let in. A page of its own: no menu, no slots, nothing an extension adds, and nothing from inside. --}}
@php
    $theme = app(\Forumwright\Settings\Theme::class);
    $approvals = app(\Forumwright\Access\Approvals::class);
    ['name' => $siteName, 'tagline' => $tagline] = $says;
    $locale = str_replace('_', '-', app()->getLocale());
    $rtl = in_array(strtok($locale, '-'), ['ar', 'he', 'fa', 'ur', 'ps', 'dv', 'yi'], true);
    $values = $theme->values();
    $which = $why === 'visitor' ? ($waiting ? 'waiting' : 'members') : $why;
    $answers = $why === 'unapproved' ? app(\Forumwright\Joining\Answers::class)->of($viewer, $viewer)['answers'] ?? [] : [];
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}" @if ($scheme = $theme->forcedScheme()) data-theme="{{ $scheme }}" @endif data-fw-corners="{{ $values['corners'] }}" data-fw-font="{{ $values['font'] }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $siteName }}</title>
    @if ($tagline !== '')<meta name="description" content="{{ $tagline }}">@endif
    @if (! $home || $waiting || ! config('forumwright.indexing'))<meta name="robots" content="noindex, nofollow">@else<link rel="canonical" href="{{ route('forumwright.home') }}">@endif
    <meta property="og:site_name" content="{{ $siteName }}">
    <meta property="og:title" content="{{ $siteName }}">
    <meta property="og:url" content="{{ route('forumwright.home') }}">
    <meta property="og:image" content="{{ app(\Forumwright\Settings\ShareImage::class)->url() }}">
    <link rel="icon" href="{{ $theme->icon(32) }}" sizes="32x32">
    <link rel="apple-touch-icon" href="{{ $theme->icon(180) }}">
    <link rel="manifest" href="{{ route('forumwright.manifest') }}">
    <meta name="theme-color" content="{{ $theme->themeColor(false) }}" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="{{ $theme->themeColor(true) }}" media="(prefers-color-scheme: dark)">
    @include('forumwright::partials.anew')
    @vite(['resources/css/app.css'])
    {{ $theme->fonts() }}
    @if ($css = $theme->css())<style id="fw-theme">{!! $css !!}</style>@endif
    <style>
        html,body{background:var(--fw-surface)} /* or the strip behind a phone's own bars has another color */
        .fw-door{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);min-height:100vh;min-height:100dvh;background:var(--fw-surface);color:var(--fw-text)}
        .fw-door-art{position:relative;overflow:hidden;background:var(--fw-accent)}.fw-door-art>svg{position:absolute;inset:0;width:100%;height:100%;overflow:visible}
        .fw-door-in{display:flex;flex-direction:column;gap:1rem;padding:clamp(1.5rem,5vw,4rem);min-width:0}
        .fw-door-in>main{margin-block:auto;display:grid;gap:1rem;justify-items:start;min-width:0;padding-block:1.5rem}
        .fw-door h1{margin:0;font-size:clamp(2rem,4.4vw,3.25rem);line-height:1.06;letter-spacing:-.03em;font-weight:800;text-wrap:balance;overflow-wrap:anywhere}
        .fw-door p{margin:0;max-width:46ch;overflow-wrap:anywhere}.fw-door .say{font-size:1.2rem;line-height:1.45;color:var(--fw-muted);max-width:32ch}.fw-door .small{color:var(--fw-muted)}
        .fw-door-do{display:flex;flex-wrap:wrap;gap:.6rem}.fw-door-do .fw-btn{min-height:3rem;padding-inline:1.5rem}
        .fw-door-name{display:flex;align-items:center;gap:.75rem;min-width:0;font-weight:700;font-size:1.15rem}.fw-door-name img{height:2rem;width:auto;max-width:100%;object-fit:contain}
        .fw-door-foot{display:flex;flex-wrap:wrap;gap:0 1.25rem;color:var(--fw-muted)}.fw-door-foot :is(a,button){display:inline-flex;align-items:center;min-height:2.75rem;color:inherit;background:none;border:0;padding:0;font:inherit;cursor:pointer}.fw-door-foot :is(a,button):hover{color:var(--fw-text)}
        @media (max-width:760px){.fw-door{grid-template-columns:minmax(0,1fr);grid-template-rows:minmax(9rem,34vh) 1fr}.fw-door-in>main{margin-block:0 auto;padding-block:.5rem}.fw-door-do{width:100%}.fw-door-do .fw-btn{flex:1 1 auto}}
    </style>
</head>
<body class="antialiased">
    @includeWhen(isset($fwSeeing), 'forumwright::door.seeing')
    <div class="fw-door" data-fw-door="{{ $which }}">
        <div class="fw-door-art" aria-hidden="true">{!! \Forumwright\View\House::door($waiting ? 'soon' : 'members', $theme->palette()['light']['accent'], __($waiting ? 'forumwright::door.sign_soon' : 'forumwright::auth.members_only')) !!}</div>
        <div class="fw-door-in">
            <div class="fw-door-name">
                @if ($theme->hasOwnLogo())
                    <img src="{{ $theme->logo() }}" alt="{{ $siteName }}" class="fw-logo-light dark:hidden"><img src="{{ $theme->logo(true) }}" alt="{{ $siteName }}" class="fw-logo-dark hidden dark:block">
                @else
                    <span class="fw-site-name"><span aria-hidden="true" class="fw-site-mark">{{ mb_strtoupper(grapheme_substr($siteName, 0, 1) ?: '') }}</span><bdi class="fw-head">{{ $siteName }}</bdi></span>
                @endif
            </div>
            <main id="main">
                @if ($viewer)<p class="small"><bdi>{{ __('forumwright::door.hello', ['name' => $viewer->display_name]) }}</bdi></p>@endif
                @if ($why === 'suspended')
                <h1>{{ __('forumwright::auth.suspended') }}</h1>
                @if (filled($viewer->suspended_reason))<p class="say">{{ __('forumwright::door.suspended_line', ['reason' => $viewer->suspended_reason]) }}</p>@endif
                @else
                <h1>{{ $why === 'visitor' ? $says['title'] : __($answers !== [] ? 'forumwright::joining.wait_title' : 'forumwright::door.'.$which.'_title') }}</h1>
                <p class="say">{{ $why === 'visitor' ? $says['line'] : __($answers !== [] ? 'forumwright::joining.wait_line' : 'forumwright::door.'.$which.'_line') }}</p>
                @endif
                @if ($answers !== [])<details class="fw-door-mine"><summary>{{ __('forumwright::joining.mine') }}</summary>@include('forumwright::joining.answers', ['plain' => true])</details>@endif
                <div class="fw-door-do">
                    @if ($why === 'visitor')
                        <a href="{{ route('login') }}" class="fw-btn fw-btn-primary">{{ __('forumwright::auth.sign_in') }}</a>
                        @if ($waiting)
                            <a href="{{ route('password.request') }}" class="fw-btn fw-btn-ghost">{{ __('forumwright::door.set_password') }}</a>
                        @elseif ($approvals->signUpsOpen())
                            <a href="{{ route('register') }}" class="fw-btn fw-btn-ghost">{{ __($approvals->requiredForNewMembers() ? 'forumwright::door.ask' : 'forumwright::auth.join') }}</a>
                        @endif
                    @elseif ($why === 'unconfirmed')
                        <form method="POST" action="{{ route('verification.send') }}">@csrf<button type="submit" class="fw-btn fw-btn-primary">{{ __('forumwright::door.confirm') }}</button></form>
                        <a href="{{ route('forumwright.settings.email') }}" class="fw-btn fw-btn-ghost">{{ __('forumwright::door.my_account') }}</a>
                    @else
                        <a href="{{ route('forumwright.settings.email') }}" class="fw-btn fw-btn-primary">{{ __('forumwright::door.my_account') }}</a>
                        <a href="{{ route('forumwright.settings.data') }}" class="fw-btn fw-btn-ghost">{{ __('forumwright::door.my_data') }}</a>
                    @endif
                </div>
                @if (session('status'))<p class="small" role="status">{{ session('status') }}</p>@endif
                @if ($why === 'visitor')
                    <p class="small">@if ($waiting){{ __('forumwright::door.has_account') }}@elseif (! $home){{ __('forumwright::door.after') }}@elseif ($approvals->signUpsOpen() && $approvals->requiredForNewMembers()){{ __('forumwright::door.asks') }}@endif</p>
                @endif
            </main>
            <footer class="fw-door-foot">
                @foreach (\Forumwright\Support\HeaderNav::oneLine(outside: true) as $item)
                    <a href="{{ $item['url'] }}">{{ $item['label'] }}</a>
                @endforeach
                @include('forumwright::partials.powered-by')
                @if ($viewer)<form method="POST" action="{{ route('logout') }}">@csrf<button type="submit">{{ __('forumwright::auth.sign_out') }}</button></form>@endif
            </footer>
        </div>
    </div>
</body>
</html>
