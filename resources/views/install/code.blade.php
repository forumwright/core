{{-- Anyone can open this page: nothing about the server in it, no versions, no folders of the host. --}}
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Install Forumwright</title>
    @include('forumwright::install.style')
    <style>
        ol { margin: 14px 0 0; padding-inline-start: 22px; display: grid; gap: 8px; font-size: 15px; } ol li { padding-inline-start: 4px; }
        .file { font-size: 15px; font-weight: 700; } .file mark { background: #ffc857; color: #1a1300; border-radius: 6px; padding: 1px 6px; }
        #code { font: 700 24px/1.3 ui-monospace, Menlo, monospace; letter-spacing: .12em; text-align: center; text-transform: uppercase; }
        #code::placeholder { color: var(--muted); opacity: .55; }
        details { margin-top: 18px; font-size: 14px; } summary { min-height: 44px; display: flex; align-items: center; cursor: pointer; font-weight: 600; color: var(--accent); }
        summary::before { content: ""; width: 8px; height: 8px; margin-inline: 3px 11px; border: solid; border-width: 0 2px 2px 0; transform: rotate(-45deg); } details[open] summary::before { transform: rotate(45deg); }
        summary::-webkit-details-marker { display: none; }
        details code { display: block; padding: 10px 12px; border-radius: 10px; background: color-mix(in srgb, var(--accent) 10%, transparent); }
    </style>
</head>
<body>
    <div class="hero"><div class="wrap">
        <div class="brand"><img src="{{ asset('brand/logo-dark.svg') }}" alt="Forumwright" height="34"></div>
        <h1>Is this your site?</h1>
        <p>One code first, so nobody else can set it up.</p>
    </div></div>

    <main class="card">
        <h2>Your setup code</h2>
        <p class="muted">Only someone who can open your site’s files can see it.</p>
        <ol>
            <li>Open your host’s file manager and go to the folder with Forumwright’s files.</li>
            <li>Open the folder <b>storage</b>. One file there has a name like this:<br><code class="file">setup-code-<mark>ABCD-2345</mark>.txt</code><br><span class="muted">Not there? Reload the file list.</span></li>
            <li>Type the part after <b>setup-code-</b> here.</li>
        </ol>
        <form method="POST" action="{{ route('forumwright.install.code') }}">
            <label for="code">Setup code</label>
            <input id="code" name="code" required maxlength="40" value="{{ $typed }}" autocomplete="off" autocorrect="off" autocapitalize="characters" spellcheck="false" placeholder="ABCD-2345" @if ($error) autofocus aria-invalid="true" aria-describedby="wrong" @endif>
            @if ($error)<p class="error" id="wrong" role="alert">{{ $error }}</p>@endif
            <button class="btn">Continue</button>
        </form>
        <details>
            <summary>Did you install with Docker?</summary>
            <p>The one-line install shows an address with the code in it: open that one. Or list the folder yourself, in the folder with your compose.yaml:</p>
            <code>docker compose exec app ls storage</code>
        </details>
        <p class="note"><b>Did your community run here before?</b> Then don’t set it up again: put your <b>.env</b> file back. Is it lost? <a href="https://community.forumwright.com/kb/170-my-env-file-is-lost">This guide</a> gets your community going again.</p>
    </main>
</body>
</html>
