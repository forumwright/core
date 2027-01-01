<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Install Forumwright</title>
    @include('forumwright::install.style')
</head>
<body>
    <div class="hero"><div class="wrap">
        <div class="brand"><img src="{{ asset('brand/logo-dark.svg') }}" alt="Forumwright" height="34"></div>
        <h1>Install your community</h1>
        <p>{{ $step === 'email' ? 'Four short steps. You can skip this one.' : 'Four short steps. About a minute.' }}</p>
        <div class="steps">@foreach (['check' => '1 · Your server', 'database' => '2 · Database', 'site' => '3 · Your site', 'email' => '4 · Email'] as $s => $label)<span @class(['on' => $s === $step])>{{ $label }}</span>@endforeach</div>
    </div></div>

    <main class="card">
        @if ($step === 'check')
            <h2>Your server</h2>
            <p class="muted">Forumwright checks it has what it needs.</p>
            <ul class="req" id="open" role="alert" hidden><li><span class="dot bad">!</span><span>Anyone can open your site’s files<span class="fix"><b></b> opens for everyone, and your database password and backups go into the same folder. In your host’s panel, point your domain at the folder “public” inside Forumwright’s folder, or ask your host to. Then reload this page.</span></span></li></ul>
            <ul class="req">
                @foreach ($requirements as $r)
                    <li><span class="dot {{ $r['ok'] ? 'ok' : 'bad' }}">{{ $r['ok'] ? '✓' : '!' }}</span><span>{{ $r['label'] }}@if (! $r['ok'])<span class="fix">{{ $r['fix'] }}</span>@elseif (! empty($r['note']))<span class="fix">{{ $r['note'] }}</span>@endif</span></li>
                @endforeach
            </ul>
            @if ($ready)
                <a class="btn" href="{{ route('forumwright.install', ['step' => 'database']) }}">Everything’s ready · Next</a>
            @else
                <p class="error">Fix what’s marked, then reload this page.</p>
            @endif
            <script>
                // From the browser, so it sees what a stranger sees. The scheduler asks again every week.
                Object.entries(@json(\Forumwright\Support\OpenFiles::FILES)).forEach(async ([file, text]) => {
                    const address = @json($url) + '/' + file;
                    const body = await fetch(address, { cache: 'no-store', redirect: 'manual' }).then((r) => (r.ok ? r.text() : ''), () => '');
                    const box = document.getElementById('open');
                    if (!body.includes(text) || !box.hidden) return;
                    box.querySelector('b').textContent = address;
                    box.hidden = false;
                    document.querySelector('.btn')?.remove();
                });
            </script>
        @elseif ($step === 'database')
            <h2>Database</h2>
            @if ($preset)
            <ul class="req"><li><span class="dot ok">✓</span><span>Connected to the {{ \Forumwright\Install\Installer::DRIVERS[$db['driver']][0] ?? $db['driver'] }} database Docker set up for you<span class="fix">{{ $db['database'] }} on {{ $db['host'] }}</span></span></li></ul>
            <a class="btn" href="{{ route('forumwright.install', ['step' => 'site']) }}">Next</a>
            @elseif ($problem !== null && ! str_starts_with($problem, \Forumwright\Install\Installer::NO_ANSWER))
            {{-- Docker picked this database: a form for another one would only puzzle. --}}
            <p class="error" tabindex="-1" autofocus>{{ Str::before($problem, '. ') }}.</p>
            <p>{{ Str::after($problem, '. ') }}</p>
            <p class="muted">Step by step: <a href="https://community.forumwright.com/kb/92-move-forumwright-to-another-server-or-host">Move Forumwright to another server or host</a> · <a href="https://community.forumwright.com/kb/91-restore-a-backup">Restore a backup</a> · <a href="https://community.forumwright.com/kb/170-my-env-file-is-lost">My .env file is lost</a></p>
            <a class="btn" href="{{ route('forumwright.install', ['step' => 'database']) }}">Try again</a>
            @else
            @if ($problem !== null)
            <p class="error">{{ $problem }}</p>
            <p class="muted">Docker’s database may still be starting: wait a few seconds, then reload this page.</p>
            @endif
            <p class="muted" data-server>{{ $problem === null ? 'Make an empty database in your host’s control panel first (MySQL or MariaDB on most hosts), then enter it here.' : 'Or enter another database, an empty one:' }}</p>
            <form method="POST" action="{{ route('forumwright.install.database') }}">
                @csrf
                <label for="driver">Type</label>
                <select id="driver" name="driver">@foreach ($drivers as $k => $d)<option value="{{ $k }}" @selected(old('driver', $db['driver']) === $k)>{{ $d[0] }}</option>@endforeach</select>
                <p class="muted" data-file hidden>Good for trying Forumwright out, or for a small community: it’s one file, and there’s nothing to fill in. You can move to MySQL, MariaDB or PostgreSQL later: make a backup, install Forumwright again with the new database, and restore the backup there.</p>
                <div class="row" data-server><div><label for="host">Host</label><input id="host" name="host" value="{{ old('host', $db['host'] ?? '127.0.0.1') }}"></div><div><label for="port">Port</label><input id="port" name="port" inputmode="numeric" value="{{ old('port', $db['port'] ?? 3306) }}"></div></div>
                <div data-server><label for="database">Database name</label><input id="database" name="database" value="{{ old('database', $db['database'] ?? '') }}"></div>
                <div class="grid2" data-server><div><label for="username">User</label><input id="username" name="username" autocomplete="off" value="{{ old('username', $db['username'] ?? '') }}"></div><div><label for="password">Password</label><input id="password" name="password" type="password" autocomplete="off"></div></div>
                <label for="prefix">Table prefix <span class="muted">(tells Forumwright’s tables from another program’s in the same database)</span></label><input id="prefix" name="prefix" value="{{ old('prefix', $db['prefix'] ?? '') }}">
                @include('forumwright::install.errors')
                <button class="btn">Connect · Next</button>
            </form>
            <script>
                (() => {
                    const ports = @json(collect($drivers)->map(fn ($d) => $d[2]));
                    const type = document.getElementById('driver');
                    const server = document.querySelectorAll('[data-server]');
                    const sync = (changed) => {
                        server.forEach((el) => { el.hidden = type.value === 'sqlite'; });
                        document.querySelector('[data-file]').hidden = type.value !== 'sqlite';
                        if (changed && ports[type.value]) document.getElementById('port').value = ports[type.value];
                    };
                    type.addEventListener('change', () => sync(true));
                    sync(false);
                })();
            </script>
            @endif
        @elseif ($step === 'site')
            <h2>Your site</h2>
            <p class="muted">Its name and address, and your own account: you’ll be its owner.</p>
            <form method="POST" action="{{ route('forumwright.install.site') }}">
                @csrf
                <input type="hidden" name="time_zone" value="{{ $site['time_zone'] ?? '' }}">
                <label for="name">Community name</label><input id="name" name="name" required maxlength="80" value="{{ old('name', $site['name'] ?? '') }}" placeholder="The Darkroom">
                <label for="url">Address</label><input id="url" name="url" required value="{{ old('url', $site['url'] ?? $url) }}">
                <div class="grid2">
                    <div><label for="handle">Your handle</label><input id="handle" name="handle" required value="{{ old('handle', $site['handle'] ?? '') }}" placeholder="ada"></div>
                    <div><label for="display_name">Your name</label><input id="display_name" name="display_name" required value="{{ old('display_name', $site['display_name'] ?? '') }}" placeholder="Ada Lovelace"></div>
                </div>
                <label for="email">Your email</label><input id="email" name="email" type="email" required value="{{ old('email', $site['email'] ?? '') }}">
                <div class="grid2">
                    <div><label for="pw">Password</label><input id="pw" name="password" type="password" required minlength="10" autocomplete="new-password"></div>
                    <div><label for="pw2">Again</label><input id="pw2" name="password_confirmation" type="password" required minlength="10" autocomplete="new-password"></div>
                </div>
                @include('forumwright::install.errors')
                <button class="btn">Next</button>
            </form>
            {{-- The site starts on the clock of whoever sets it up. Admin → Site changes it. --}}
            <script>try { document.querySelector('[name=time_zone]').value = Intl.DateTimeFormat().resolvedOptions().timeZone ?? ''; } catch {}</script>
        @else
            @php $pick = old('service', $mail['service'] ?? 'smtp'); $failed = $steps !== [] && ! $mailWorks; @endphp
            <h2>How should we send email?</h2>
            <p class="muted">People need it to confirm their sign-up and to get back in when they forget a password.</p>
            <form id="mail" method="POST" action="{{ route('forumwright.install.mail') }}" autocomplete="off">
                @csrf
                <div class="tiles" role="radiogroup" aria-label="How should we send email?">
                    @foreach ($services as $k => [$label, $letter, $bg, $fg, $say])
                        <label class="tile"><input type="radio" name="service" value="{{ $k }}" @checked($pick === $k)><span class="badge" aria-hidden="true" style="background:{{ $bg }};color:{{ $fg }}">{{ $letter }}</span><span><b>{{ $label }}</b><small>{{ $say }}</small></span></label>
                    @endforeach
                </div>
                <div data-for="smtp mailwright postmark mailgun ses">
                    <div class="row" data-for="smtp postmark mailgun ses">
                        <div data-for="smtp"><label for="m-host">Server</label><input id="m-host" name="host" value="{{ old('host', ($mail['service'] ?? '') === 'smtp' ? $mail['host'] : '') }}" placeholder="smtp.your-host.com" autocapitalize="none" spellcheck="false"></div>
                        <div data-for="mailgun"><label for="m-region">Region</label><select id="m-region" name="region"><option value="us" @selected(($mail['region'] ?? '') === 'us')>United States</option><option value="eu" @selected(($mail['region'] ?? '') === 'eu')>Europe</option></select></div>
                        <div data-for="ses"><label for="m-aws">Region</label><select id="m-aws" name="region">@foreach ($regions as $r)<option value="{{ $r }}" @selected(($mail['region'] ?? '') === $r)>{{ $r }}</option>@endforeach</select></div>
                        <div data-for="postmark"><label for="m-token">Server API token</label><input id="m-token" name="secret" type="password" autocomplete="new-password" placeholder="{{ ($mail['service'] ?? '') === 'postmark' && $mail['secret'] !== '' ? 'Entered. Leave empty to keep it.' : '' }}"></div>
                        <div><label for="m-port">Port</label><input id="m-port" name="port" inputmode="numeric" value="{{ old('port', $mail['port'] ?? 587) }}"></div>
                    </div>
                    <div data-for="mailwright"><label for="m-url">Address of your Mailwright</label><input id="m-url" name="host" type="url" value="{{ ($mail['service'] ?? '') === 'mailwright' ? $mail['host'] : '' }}" placeholder="https://mail.your-site.com"></div>
                    <div data-for="mailwright"><label for="m-key">Site key</label><input id="m-key" name="secret" type="password" autocomplete="new-password" placeholder="{{ ($mail['service'] ?? '') === 'mailwright' && $mail['secret'] !== '' ? 'Entered. Leave empty to keep it.' : '' }}"></div>
                    <div class="grid2" data-for="smtp mailgun ses"><div><label for="m-user">Username</label><input id="m-user" name="username" value="{{ old('username', $mail['username'] ?? '') }}" autocapitalize="none" spellcheck="false"></div><div><label for="m-pass">Password</label><input id="m-pass" name="secret" type="password" autocomplete="new-password" placeholder="{{ in_array($mail['service'] ?? '', ['smtp', 'mailgun', 'ses'], true) && $mail['secret'] !== '' ? 'Entered. Leave empty to keep it.' : '' }}"></div></div>
                    <div class="grid2"><div><label for="m-from">From address</label><input id="m-from" name="from_address" type="email" value="{{ old('from_address', $mail['from_address'] ?? '') }}" placeholder="hello@your-site.com"></div><div><label for="m-name">From name</label><input id="m-name" name="from_name" value="{{ old('from_name', $mail['from_name'] ?? $site['name']) }}"></div></div>
                </div>
            </form>
            @if ($steps !== [])
                <ul class="req" id="result" role="status" style="scroll-margin-top:120px">
                    @foreach ($steps as $s)<li><span class="dot {{ $s['ok'] ? 'ok' : 'bad' }}" aria-hidden="true">{{ $s['ok'] ? '✓' : '!' }}</span><span style="min-width:0;overflow-wrap:anywhere">{{ $s['title'] }}<span class="fix">{{ $s['text'] }}</span></span></li>@endforeach
                </ul>
            @endif
            @include('forumwright::install.errors')
            <form id="finish" method="POST" action="{{ route('forumwright.install.finish') }}">@csrf</form>
            <div class="buttons">
                @if ($mailWorks)<button class="btn" form="finish" data-busy="Installing…">Install Forumwright</button>@endif
                <button class="btn {{ $mailWorks ? 'line' : '' }}" form="mail" data-for="smtp mailwright postmark mailgun ses" data-busy="Sending…">{{ $mailWorks ? 'Send another' : ($failed ? 'Try again' : 'Send me a test') }}</button>
                @unless ($mailWorks)<button class="btn line" form="finish" name="skip" value="1" data-skip data-busy="Installing…">Skip for now</button>@endunless
            </div>
            <p class="muted" data-for="smtp mailwright postmark mailgun ses">The test goes to {{ $site['email'] }}. If you skip this, set it up later in Admin → Email.</p>
            <p class="note">After it’s installed, add this line to your host’s cron jobs, so emails, digests and clean-ups run (every minute):<br><code>{{ \Forumwright\Support\MissedTasks::cronLine() }}</code></p>
            <script>
                (() => {
                    const pick = () => document.querySelector('[name=service]:checked')?.value;
                    const skip = document.querySelector('[data-skip]');
                    const sync = () => {
                        // Innermost last: a field shows only when every group around it does. Hidden fields aren't sent.
                        document.querySelectorAll('[data-for]').forEach((el) => { el.hidden = !el.dataset.for.split(' ').includes(pick()); });
                        document.querySelectorAll('#mail input:not([type=radio]):not([type=hidden]), #mail select').forEach((el) => { el.disabled = el.closest('[hidden]') !== null; });
                        if (skip) skip.textContent = pick() === 'log' ? 'Install Forumwright' : 'Skip for now';
                    };
                    document.querySelectorAll('[name=service]').forEach((el) => el.addEventListener('change', sync));
                    document.querySelectorAll('form').forEach((f) => f.addEventListener('submit', (e) => { setTimeout(() => {
                        document.querySelectorAll('.btn').forEach((b) => { b.disabled = true; });
                        if (e.submitter?.dataset.busy) e.submitter.textContent = e.submitter.dataset.busy;
                    }); }));
                    addEventListener('pageshow', (e) => { if (e.persisted) location.reload(); });
                    sync();
                })();
            </script>
        @endif
        @if ($errors->any())
            {{-- What went wrong stands at the end of the form: on a phone that's below what you see. The focus on it reads it out. --}}
            <script>{ const e = document.querySelector('form .error'); e?.focus({ preventScroll: true }); e?.scrollIntoView({ block: 'center' }); }</script>
        @endif
    </main>
</body>
</html>
