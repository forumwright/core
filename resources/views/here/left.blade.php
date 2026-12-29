{{-- Signed out, from a page of ours on another address: this browser's drafts go, as app.js does it, and back. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark"> {{-- or it flashes white in dark mode --}}
    <meta name="robots" content="noindex">
    <title>{{ __('forumwright::auth.sign_out') }}</title>
    <noscript><meta http-equiv="refresh" content="0;url={{ $back }}"></noscript>
</head>
<body>
    <p><a id="back" href="{{ $back }}">{{ __('forumwright::ui.here_back') }}</a></p>
    <script>
        try { Object.keys(localStorage).filter((k) => k.startsWith('fw-draft:')).forEach((k) => localStorage.removeItem(k)); } catch {}
        location.replace(document.getElementById('back').href);
    </script>
</body>
</html>
