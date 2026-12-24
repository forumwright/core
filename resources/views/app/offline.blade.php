{{-- Shown by the installed app when there's no connection. Everything inline: it has to work with nothing else loaded. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('forumwright::ui.offline_title') }} · {{ $siteName }}</title>
    <style>
        :root { color-scheme: light dark; --bg: #f6f7f9; --card: #fff; --text: #1c2330; --muted: #5a6474; --accent: #2b59c3; --on: #fff; }
        @media (prefers-color-scheme: dark) { :root { --bg: #0f141c; --card: #171e29; --text: #e6eaf1; --muted: #9aa4b5; --accent: #7aa2ff; --on: #0b1220; } }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100dvh; display: grid; place-items: center; padding: 1.5rem; background: var(--bg); color: var(--text); font: 16px/1.5 system-ui, -apple-system, "Segoe UI", sans-serif; }
        main { max-width: 26rem; width: 100%; text-align: center; background: var(--card); border-radius: 20px; padding: 2.25rem 1.75rem; box-shadow: 0 10px 40px rgb(15 23 42 / .08); }
        .icon { width: 64px; height: 64px; margin: 0 auto 1rem; display: grid; place-items: center; border-radius: 18px; background: color-mix(in srgb, var(--accent) 14%, transparent); color: var(--accent); }
        h1 { font-size: 1.35rem; margin: 0 0 .4rem; }
        p { margin: 0 0 1.5rem; color: var(--muted); }
        button { font: inherit; font-weight: 700; border: 0; border-radius: 999px; padding: .75rem 1.5rem; background: var(--accent); color: var(--on); cursor: pointer; }
        button:focus-visible { outline: 3px solid var(--text); outline-offset: 3px; }
    </style>
</head>
<body>
    <main>
        <div class="icon" aria-hidden="true"><svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 8.8a15 15 0 0 1 4.2-2.6M10 5.1A15 15 0 0 1 22 8.8M5 12.4a10 10 0 0 1 5.2-2.3M14.8 10.4A10 10 0 0 1 19 12.4M8.5 16a5 5 0 0 1 7 0M12 20h.01M3 3l18 18"/></svg></div>
        <h1>{{ __('forumwright::ui.offline_title') }}</h1>
        <p>{{ __('forumwright::ui.offline_body', ['name' => $siteName]) }}</p>
        <button type="button" onclick="location.reload()">{{ __('forumwright::ui.offline_retry') }}</button>
    </main>
    <script>addEventListener('online', () => location.reload());</script>
</body>
</html>
