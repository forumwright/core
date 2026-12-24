@extends('forumwright::layouts.app', ['title' => 'Toolkit', 'noindex' => true, 'wide' => true])

@push('head')
<style>
    .fwg-hero { border-radius: 22px; padding: clamp(22px, 3vw, 30px); color: #fff; --deep: oklch(from var(--fw-accent) .23 calc(c * .55) h); --mid: oklch(from var(--fw-accent) .47 c h); /* look: the band is dark under every theme */
        background: radial-gradient(75% 170% at 100% 0%, var(--mid) 0%, transparent 66%), linear-gradient(120deg, var(--deep), color-mix(in srgb, var(--mid) 42%, var(--deep))); box-shadow: 0 24px 48px -28px var(--deep); }
    .fwg-pick { display: inline-flex; flex-wrap: wrap; padding: 4px; border-radius: 26px; background: rgb(255 255 255 / .16); } /* look: on the dark band */
    .fwg-pick button { display: inline-flex; align-items: center; gap: 7px; min-block-size: 44px; padding: 0 15px; border-radius: 999px; color: #fff; font-weight: 600; cursor: pointer; } /* look: on the dark band */
    .fwg-pick [aria-pressed='true'] { background: #fff; color: #10182b; } /* look: on the dark band */
    .fwg-pick :focus-visible { outline-color: #fff; } /* look: on the dark band */
    .fwg-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(420px, 100%), 1fr)); gap: 18px; }
    .fwg-all { grid-column: 1 / -1; }
    .fwg-code { display: block; margin: 0; padding: 12px 20px; border-block-start: 1px solid var(--fw-line); background: var(--fw-bg); color: var(--fw-muted); overflow-x: auto; font: 12.5px/1.6 ui-monospace, Menlo, monospace; direction: ltr; text-align: left; border-end-start-radius: var(--fw-radius); border-end-end-radius: var(--fw-radius); } /* look: code reads from left to right everywhere */
    .fwg-name { color: var(--fw-accent); background: var(--fw-accent-soft); padding: 4px 10px; border-radius: 8px; font: 600 12.5px ui-monospace, Menlo, monospace; }
    .fwg-row { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; }
    .fwg-stack { display: grid; gap: 16px; }
    html[data-look='forest'] { --fw-accent: #1b6b45; --fw-accent-soft: #e0f3e8; --fw-on-accent: #fff; --fw-radius: 20px; } /* look: an example theme */
    html[data-look='forest'][data-theme='dark'] { --fw-accent: #6fdcaa; --fw-accent-soft: #14352a; --fw-on-accent: #06140e; } /* look: an example theme */
    html[data-look='plum'] { --fw-accent: #7b2f8f; --fw-accent-soft: #f6e8fa; --fw-on-accent: #fff; --fw-radius: 6px; } /* look: an example theme */
    html[data-look='plum'][data-theme='dark'] { --fw-accent: #e0a1f2; --fw-accent-soft: #3a1c45; --fw-on-accent: #1c0823; } /* look: an example theme */
    @include('forumwright::admin.hero-styles')
</style>
@endpush

@section('content')
<div class="fwg-stack">
    <header class="fwg-hero">
        <p class="font-semibold opacity-85">Forumwright toolkit</p>
        <h1 class="mt-1 mb-2 text-3xl font-bold text-white sm:text-4xl">Every extension, one look</h1>
        <p class="max-w-2xl text-[16.5px] opacity-90">17 ready-made parts. They follow each community’s own colors, dark mode, phones and reading direction by themselves.</p>
        <div class="fwg-row mt-5" data-fwg>
            <div class="fwg-pick" role="group" aria-label="Light or dark"><button type="button" data-set="theme" data-to="light">{{ \Forumwright\View\Icons::svg('sun', 18) }}Light</button><button type="button" data-set="theme" data-to="dark">{{ \Forumwright\View\Icons::svg('moon', 18) }}Dark</button></div>
            <div class="fwg-pick" role="group" aria-label="Community colors"><button type="button" data-set="look" data-to="">Yours</button><button type="button" data-set="look" data-to="forest">Forest</button><button type="button" data-set="look" data-to="plum">Plum</button></div>
            <div class="fwg-pick" role="group" aria-label="Reading direction"><button type="button" data-set="dir" data-to="ltr">Left to right</button><button type="button" data-set="dir" data-to="rtl">Right to left</button></div>
        </div>
    </header>

    @foreach ($sections as $heading => [$about, $parts])
        <div class="pt-3"><h2 class="text-[23px] font-bold">{{ $heading }}</h2><p class="text-fw-muted">{{ $about }}</p></div>
        <div class="fwg-grid">
            @foreach ($parts as $part => [$what, $wide])
                <section @class(['fw-card fwk-card flex flex-col', 'fwg-all' => $wide]) aria-label="{{ $part }}" id="{{ $part }}">
                    <div class="fwg-row border-b border-fw-line px-5 py-3.5"><span class="fwg-name">{{ $part }}</span><span class="text-sm text-fw-muted">{{ $what }}</span></div>
                    <div @class(['flex-1', 'p-5' => $part !== 'table', 'fwg-row content-start' => in_array($part, ['button', 'badge', 'avatar', 'dialog', 'form', 'menu', 'toast'], true), 'fwg-stack content-start' => in_array($part, ['field', 'select', 'notice'], true), 'grid grid-cols-[repeat(auto-fit,minmax(170px,1fr))] content-start gap-x-6 gap-y-3' => $part === 'choice'])>@include("forumwright::gallery.examples.{$part}")</div>
                    <pre class="fwg-code" tabindex="0" aria-label="Code">{{ $code[$part] }}</pre>
                </section>
            @endforeach
        </div>
    @endforeach

    <div class="pt-3"><h2 class="text-[23px] font-bold">{{ count($icons) }} icons, by name</h2><p class="text-fw-muted">The names stay the same within a major version, and an extension can add its own. With a label a screen reader reads it; without one it only decorates.</p></div>
    <pre class="fwg-code fw-card" tabindex="0" aria-label="Code">{{ $code['icon'] }}</pre>
    <ul class="grid grid-cols-[repeat(auto-fill,minmax(112px,1fr))] gap-3">
        @foreach ($icons as $icon)<li class="fw-card grid justify-items-center gap-2 px-2 pt-4 pb-3 text-center"><span class="text-fw-accent"><x-fw::icon :name="$icon" size="28" /></span><code class="text-xs">{{ $icon }}</code></li>@endforeach
    </ul>
</div>
<script>
    (() => {
        const html = document.documentElement;
        html.dataset.theme ||= matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
        const now = (k) => (k === 'dir' ? html.dir : html.dataset[k] || '');
        const buttons = document.querySelectorAll('[data-fwg] [data-set]');
        const mark = () => buttons.forEach((b) => b.setAttribute('aria-pressed', String(now(b.dataset.set) === b.dataset.to)));
        buttons.forEach((b) => b.addEventListener('click', () => { if (b.dataset.set === 'dir') html.dir = b.dataset.to; else html.dataset[b.dataset.set] = b.dataset.to; mark(); }));
        mark();
    })();
</script>
@endsection
