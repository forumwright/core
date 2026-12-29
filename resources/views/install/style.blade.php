    <style>
        :root { color-scheme: light dark; --bg: #f6f7f9; --card: #fff; --text: #1c2330; --muted: #5a6474; --line: #dde2ea; --accent: #2b59c3; --ok: #14713d; --bad: #b42318; }
        @media (prefers-color-scheme: dark) { :root { --bg: #0f141c; --card: #171e29; --text: #e6eaf1; --muted: #9aa4b5; --line: #2a3443; --accent: #7aa2ff; --ok: #6fdc9b; --bad: #ff8a80; } }
        * { box-sizing: border-box; }
        body { margin: 0; font: 16px/1.55 system-ui, -apple-system, "Segoe UI", sans-serif; background: var(--bg); color: var(--text); }
        .hero { background: linear-gradient(135deg, #0d1b3d, #1b3a80 60%, #2b59c3); color: #fff; padding: 40px 20px 80px; }
        .wrap { max-width: 640px; margin: 0 auto; }
        .brand { display: flex; align-items: center; gap: 10px; font-weight: 800; font-size: 20px; }
        .brand img { display: block; height: 34px; width: auto; }
        h1 { margin: 18px 0 4px; font-size: 30px; line-height: 1.15; }
        .hero p { margin: 0; opacity: .85; }
        .steps { display: flex; gap: 8px; margin-top: 18px; flex-wrap: wrap; }
        .steps span { padding: 4px 12px; border-radius: 999px; font-size: 13px; font-weight: 700; background: rgb(255 255 255 / .12); }
        .steps span.on { background: #ffc857; color: #1a1300; }
        .card { background: var(--card); border: 1px solid var(--line); border-radius: 18px; padding: 24px; margin: -56px auto 24px; max-width: 640px; width: calc(100% - 32px); box-shadow: 0 18px 40px -20px rgb(13 27 61 / .5); }
        h2 { margin: 0 0 6px; font-size: 20px; }
        .muted { color: var(--muted); font-size: 14px; }
        .muted a { color: var(--accent); font-weight: 600; }
        ul.req { list-style: none; padding: 0; margin: 16px 0; display: grid; gap: 8px; }
        ul.req li { display: grid; grid-template-columns: 22px 1fr; gap: 10px; font-size: 15px; }
        .dot { width: 20px; height: 20px; border-radius: 50%; display: grid; place-items: center; color: #fff; font-size: 12px; font-weight: 900; margin-top: 2px; }
        .dot.ok { background: var(--ok); } .dot.bad { background: var(--bad); }
        .fix { display: block; color: var(--muted); font-size: 13px; }
        label { display: block; font-weight: 600; font-size: 14px; margin: 14px 0 6px; }
        input, select { width: 100%; font: inherit; color: var(--text); background: var(--card); border: 1.5px solid var(--line); border-radius: 10px; padding: 10px 12px; }
        select { height: 48px; } /* Safari makes it shorter than the fields beside it, and ignores a min-height */
        input:focus, select:focus { outline: none; border-color: var(--accent); box-shadow: 0 0 0 3px color-mix(in srgb, var(--accent) 22%, transparent); }
        .row { display: grid; grid-template-columns: 1fr 120px; gap: 12px; }
        .grid2 { display: grid; grid-template-columns: 1fr 1fr; gap: 0 12px; }
        @media (max-width: 520px) { .grid2, .row { grid-template-columns: 1fr; } }
        .btn { display: inline-flex; align-items: center; justify-content: center; min-height: 44px; padding: 0 20px; border-radius: 999px; border: 0; background: var(--accent); color: #fff; font: inherit; font-weight: 800; cursor: pointer; text-decoration: none; margin-top: 20px; }
        .btn[disabled] { opacity: .5; cursor: default; }
        .error { color: var(--bad); font-weight: 600; font-size: 14px; margin-top: 8px; }
        .error:focus { outline: none; }
        .note { margin-top: 16px; padding: 12px 14px; border-radius: 12px; background: color-mix(in srgb, var(--accent) 10%, transparent); font-size: 14px; }
        .tiles { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; margin-top: 14px; }
        .tile { display: flex; gap: 12px; align-items: center; min-height: 74px; margin: 0; padding: 12px 14px; border-radius: 16px; border: 2px solid var(--line); cursor: pointer; position: relative; }
        .tile:has(:checked) { border-color: var(--accent); box-shadow: 0 0 0 3px color-mix(in srgb, var(--accent) 16%, transparent); }
        .tile:has(:focus-visible) { outline: 3px solid var(--accent); outline-offset: 2px; }
        .tile input { position: absolute; inset: 0; opacity: 0; width: 100%; height: 100%; cursor: pointer; }
        .tile > span:last-child { min-width: 0; } .tile b { display: block; font-size: 15px; } .tile small { display: block; font-size: 13px; line-height: 1.35; font-weight: 400; color: var(--muted); }
        .badge { flex: none; width: 42px; height: 42px; border-radius: 13px; display: grid; place-items: center; font-weight: 800; font-size: 19px; }
        .buttons { display: flex; flex-wrap: wrap; gap: 10px; margin: 20px 0 10px; } .buttons .btn { margin: 0; }
        .btn.line { background: transparent; color: var(--text); border: 1.5px solid var(--line); }
        @media (max-width: 520px) { .tiles { grid-template-columns: 1fr; } .buttons .btn { width: 100%; } }
        @media (prefers-color-scheme: dark) { .btn:not(.line) { color: #0d1526; } }
        [hidden] { display: none !important; }
        code { font-family: ui-monospace, Menlo, monospace; font-size: 13px; overflow-wrap: anywhere; }
    </style>
