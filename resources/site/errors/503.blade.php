{{-- Maintenance (php artisan down, during a deploy with database changes): calm, branded, reloads by itself. --}}
{{-- In the second an update swaps the files, this page can meet the code from before it, still in memory: then it asks nothing. --}}
@php
    try {
        $update = \Forumwright\Update\Updater::waitsForItsPage();
        $waiting = $update ? null : \Forumwright\Backup\Backups::unfinished();
        $made = $waiting ? \Forumwright\Backup\Backups::madeAt($waiting['backup']) : null;
        $held = $waiting && \Forumwright\Backup\Backups::held();
        $again = $waiting && ! $held && \Forumwright\Backup\Backups::canTryAgain() ? url(\Forumwright\Backup\TryAgainController::PATH) : null;
    } catch (\Throwable) {
        [$update, $waiting, $made, $held, $again] = [false, null, null, false, null];
    }
    $open = $update || $waiting !== null;
@endphp
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta http-equiv="refresh" content="{{ $open ? 60 : 5 }}">
    <title>{{ $open ? __('Putting everything back') : __('Updating, back in a moment') }}</title>
    <style>
        :root { color-scheme: light dark; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; font: 16px/1.5 system-ui, -apple-system, "Segoe UI", sans-serif; background: #f6f7f9; color: #1c2330; }
        @media (prefers-color-scheme: dark) { body { background: #0f141c; color: #e6eaf1; } }
        main { text-align: center; padding: 24px; max-width: 28rem; }
        .s { width: 34px; height: 34px; margin: 0 auto 16px; border-radius: 50%; border: 3px solid #2b59c333; border-top-color: #2b59c3; animation: r .8s linear infinite; }
        @keyframes r { to { transform: rotate(1turn); } }
        @media (prefers-reduced-motion: reduce) { .s { animation: none; } }
        h1 { font-size: 20px; margin: 0 0 4px; }
        p { margin: 0; opacity: .75; }
        details { margin-top: 20px; text-align: start; }
        summary { min-height: 44px; display: grid; place-items: center; cursor: pointer; font-weight: 600; }
        details p { margin-top: 8px; }
        button { margin: 14px 0 6px; min-height: 44px; padding: 0 22px; border: 0; border-radius: 999px; background: #2b59c3; color: #fff; font: inherit; font-weight: 700; cursor: pointer; }
        button:focus-visible { outline: 3px solid #7aa2ff; outline-offset: 2px; }
    </style>
</head>
<body>
<main>
    <div class="s" aria-hidden="true"></div>
    @if ($open)
        <h1>{{ __('Putting everything back') }}</h1>
        <p>{{ __('This site is being put back from its backup. This page reloads by itself.') }}</p>
        <details>
            <summary>{{ __('Is this your site?') }}</summary>
            @if ($update)
                <p>{{ __('An update stopped halfway. The site stays closed until you go back to the update’s page and press “Try again”. Only that page can put the previous version’s files back and open the site. Closed that page? It’s in your browser’s history, and its address has “fw-update” in it.') }}</p>
            @else
                <p>{{ $made ? __('Everything is in the backup from :date (UTC), and nothing in it gets lost.', ['date' => $made->isoFormat('LLL')]) : __('Everything is in the backup, and nothing in it gets lost.') }}</p>
                @if ($held)
                    <p>{{ __('It’s being put back right now. The site opens by itself when everything is in.') }}</p>
                @else
                    <p>{{ __('Putting it back stopped before everything was in.') }}@if ($waiting['tries'] < 10) {{ __('It tries again by itself every few minutes, from the beginning.') }}@else {{ __('It tried ten times and doesn’t try by itself anymore. Look at your hosting panel: if the disk or the database is full, make some room. Then press the button here, or run') }} <code>php artisan forumwright:restore --unfinished</code>@endif</p>
                    @if ($again)
                        <form method="post" action="{{ $again }}"><button>{{ __('Try again now') }}</button></form>
                    @endif
                @endif
            @endif
            <p>{{ __('Still closed? The disk or the database may be full: make some room first.') }}</p>
        </details>
    @else
        <h1>{{ __('Updating, back in a moment') }}</h1>
        <p>{{ __('We’re putting a new version in place. This page reloads by itself.') }}</p>
        @isset($afterUpdate)
            <details>
                <summary>{{ __('Is this your site?') }}</summary>
                <p>{{ __('The new version’s files are here, but its database step hasn’t run. Your cron job does it within a minute. Or run this in your site’s folder:') }} <code>php artisan forumwright:after-update</code></p>
            </details>
        @endisset
    @endif
</main>
</body>
</html>
