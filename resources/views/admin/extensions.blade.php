@php
    $label = ['installed' => 'Installed', 'browse' => 'Browse', 'updates' => 'Updates', 'server' => 'This server'];
    $face = fn (string $icon, string $color, string $more = '') => new \Illuminate\Support\HtmlString('<span class="fwx-face '.$more.'" style="--c:'.e($color).'">'.\Forumwright\View\Icons::svg($icon, 26).'</span>');
    $needs = \Forumwright\Extensions\Needs::words(...);
@endphp
<x-filament-panels::page>
<div class="fwa fwx" x-data="fwExtensions({ next: @js(url(\Forumwright\Extensions\Job::PATH)), home: @js(static::getUrl()), working: @js($screen === 'working') })" x-on:fw-extension-change.window="run($event.detail.token)" wire:init="load">
    <style>@include('forumwright::admin.extension-styles')</style>

    {{-- While a change runs the site may be closed for a moment, so this part never asks the page's own server side. --}}
    <section class="fh good fwx-now" x-show="busy" x-cloak aria-live="polite">
        <i class="fh-glow"></i>
        <div class="fwx-now-in">
            <div class="fwx-now-top"><span class="fh-ico">{{ $icon('download', 28) }}</span><div><h2 x-text="title">{{ $title ?? 'One moment' }}</h2><p>Your community stays open, except for a few seconds when the database changes. You can close this page: come back and it goes on.</p></div></div>
            <div class="fwx-bar" role="progressbar" aria-valuemin="0" aria-valuemax="5" x-bind:aria-valuenow="at"><i x-bind:style="`inline-size:${Math.max(4, at * 20)}%`"></i></div>
            <p x-text="says"></p>
        </div>
    </section>
    <ol class="fwa-card fwx-steps" x-show="busy" x-cloak>
        <template x-for="(s, i) in steps" x-bind:key="i">
            <li x-bind:class="{ 'is-done': i < at, 'is-now': i === at }"><span class="fwx-dot"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg></span>
                <div><b x-text="s[0]"></b><small x-text="i === 1 && packages.length ? packages.join(', ') : s[1]"></small></div><span class="fwx-took" x-text="took[i] !== undefined ? took[i] + ' s' : (i === at ? 'now' : '')"></span></li>
        </template>
    </ol>

    <div class="fwx-all" x-show="! busy" @if ($screen === 'working') x-cloak @endif>
        @if (! in_array($screen, ['working', 'failed', 'one'], true))
            <nav class="fwx-tabs" aria-label="Extensions">
                @foreach ($label as $key => $text)
                    <button type="button" wire:click="show('{{ $key }}')" x-on:click="$el.scrollIntoView({ inline: 'center', block: 'nearest' })" @if ($tab === $key) aria-current="page" x-init="$el.scrollIntoView({ inline: 'center', block: 'nearest' })" @endif>{{ $text }}@if ($key === 'updates' && $newer !== [])<span class="fwx-n">{{ count($newer) }}</span>@endif</button>
                @endforeach
            </nav>
        @endif

        @if ($screen === 'failed')
            <x-forumwright::admin.hero :hero="$hero"><button type="button" class="fh-do" wire:click="seen">OK</button></x-forumwright::admin.hero>
            <div class="fwx-two">
                <ol class="fwa-card fwx-steps">
                    @php
                        $words = ['resolve' => ['Versions chosen', ''], 'fetch' => ['Downloaded', implode(', ', array_map(fn ($p) => $p['name'].' '.$p['version'], array_filter($job['packages'] ?? [], fn ($p) => in_array($p['name'], $job['what'], true))))], 'autoload' => ['Files put in place', 'Beside Forumwright’s own, never over them'], 'try' => ['Tried out, only for you', 'Nobody else got it yet'], 'apply' => ['Database and switch', ''], 'check' => ['Site checked', 'Your home page was opened as a visitor'], 'undo' => ['Everything put back', 'As it was before']];
                        $went = array_intersect_key($job['at'] ?? [], $words);
                        $last = array_key_last(array_diff_key($went, ['undo' => 1]));
                    @endphp
                    @foreach ($went as $step => $when)
                        <li @class(['is-done' => $step !== $last, 'is-bad' => $step === $last])><span class="fwx-dot">{{ $icon($step === $last ? 'close' : ($step === 'undo' ? 'undo' : 'check'), 16) }}</span><div><b>{{ $step === $last ? 'Stopped at: '.lcfirst($words[$step][0]) : $words[$step][0] }}</b><small>{{ $words[$step][1] }}</small></div><time class="fwx-took">{{ \Forumwright\Members\Zones::atSite((int) $when)->format('H:i:s') }}</time></li>
                    @endforeach
                    @if (! isset($went['undo']))<li class="is-done"><span class="fwx-dot">{{ $icon('undo', 16) }}</span><div><b>Everything put back</b><small>As it was before</small></div></li>@endif
                </ol>
                <div class="fwa-card fwa-pad">
                    <h3 class="fwa-h">What went wrong</h3>
                    <p class="fwx-p">{{ $bare($job['message'] ?? 'It stopped.') }}</p>
                    @if (! empty($job['note']))<p class="fwx-p">{{ $job['note'] }}</p>@endif
                    @if (! empty($job['by_hand']))<p class="fwa-alert">The database couldn’t be put back by itself. Restore the backup {{ $job['by_hand'] }} under <a href="{{ \Forumwright\Admin\Pages\BackupsAdmin::getUrl() }}">Backups</a>.</p>@endif
                    @if ($said($job['detail'] ?? null))<p class="fwx-p">{{ $bare($job['detail']) }}</p>@elseif (! empty($job['detail']))<pre class="fwx-code" dir="ltr" tabindex="0">{{ $bare($job['detail']) }}</pre><p class="fwa-muted">For the extension’s developer. It has nothing about your members.</p>@endif
                </div>
            </div>
        @elseif ($screen === 'installed')
            <x-forumwright::admin.hero :hero="$hero">
                @if ($allOff)
                @elseif ($safeMode)<a class="fh-do" href="{{ $safeModeOffUrl }}">Leave safe mode</a>
                @elseif ($risky = collect($rows)->first(fn ($r) => $r['risks'] !== [] && $r['enabled']))
                    @if ($risky['newer'] && $owner)<button type="button" class="fh-do" wire:click="update([{{ \Illuminate\Support\Js::from($risky['package']) }}])">Update {{ $risky['ext']->name }}</button>
                    @else<button type="button" class="fh-do" wire:click="turnOff({{ \Illuminate\Support\Js::from($risky['ext']->id) }})">Turn off {{ $risky['ext']->name }}</button>@endif
                @elseif ($newer !== [])<button type="button" class="fh-do" wire:click="show('updates')">{{ count($newer) === 1 ? 'See the update' : 'See '.count($newer).' updates' }}</button>
                @else<button type="button" class="fh-do" wire:click="show('browse')">Find extensions</button>@endif
            </x-forumwright::admin.hero>
            @if ($gone !== [])
                <div class="fwa-card fwx-row">{{ $face('warning', '#a33b0d', 'is-soft') }}<div class="fwx-say"><p><b>{{ implode(', ', $gone) }}</b> <span class="fwx-tag is-wait">Files missing</span></p><p class="fwa-muted">{{ count($gone) === 1 ? 'It’s on, but its files aren’t on this server, so it doesn’t run.' : 'They’re on, but their files aren’t on this server, so they don’t run.' }} {{ $canRebuild ? 'The backup you restored knows which versions you had.' : 'Install it again, or copy its folder back into “extensions”.' }} What members made is still in the database.</p></div>
                    <div class="fwx-do">@if ($owner && $canRebuild)<button type="button" class="fwx-btn is-main" wire:click="rebuild">Install them again</button>@endif<button type="button" class="fwx-btn" wire:click="forgetGone">Leave {{ count($gone) === 1 ? 'it' : 'them' }} off</button></div></div>
            @endif
            @php
                [$look, $fine] = collect($rows)->partition(fn ($r) => $r['failure'] || $r['incompatible'] || $r['risks'] !== [] || $r['newer'] || $r['number'] !== null || ($r['waiting'] > 0 && ! $r['running']))->all();
                $many = count($rows) > 8; // then a field finds one faster than looking does
                $words = fn ($r): string => $r['ext']->name.' '.$r['ext']->description.' '.$r['ext']->id;
            @endphp
            <div class="fwx-all" @if ($many) x-data="{ find: '', plain: (t) => t.toLowerCase().normalize('NFD').replace(/\p{M}/gu, ''), fits(t) { t = this.plain(t); return this.plain(this.find).split(/\s+/).every((w) => t.includes(w)) } }" @endif>
            @if ($many)
                <label class="fwx-search is-list">{{ $icon('search', 20) }}<span class="sr-only">Find one of your extensions</span><input type="search" x-model="find" placeholder="Find one of your {{ count($rows) }} extensions" autocomplete="off" spellcheck="false"></label>
            @endif
            @foreach (['Need a look' => $look, '' => $fine] as $heading => $group)
                @if ($group->isNotEmpty())
                    <div class="fwa-card fwx-list" @if ($many) x-show="@js($group->map($words)->values()).some((t) => fits(t))" @endif>
                        @if ($heading !== '')<h3 class="fwa-h fwx-top">{{ $heading }}</h3>@endif
                        @foreach ($group as $r)
                            @php $e = $r['ext']; @endphp
                            <div class="fwx-row" wire:key="ext-{{ $e->id }}" @if ($many) x-show="fits(@js($words($r)))" @endif>
                                {{ $face($e->icon, $e->color) }}
                                <div class="fwx-say">
                                    <p><b>{{ $e->name }}</b> <span class="fwa-muted">{{ $e->version }}</span>@if ($r['number'] !== null) <a class="fwx-n" href="{{ $r['settings'] }}" title="{{ $r['tip'] ?? 'Waiting in '.$e->name }}">{{ $r['number'] }}</a>@endif
                                        @if ($r['risks'] !== [])<span class="fwx-tag is-bad">Security problem</span>@endif @if ($r['failure'])<span class="fwx-tag is-bad">Turned off by Forumwright</span>@elseif ($r['incompatible'])<span class="fwx-tag is-wait">Not compatible</span>@elseif ($r['newer'])<span class="fwx-tag is-new">Update to {{ $r['newer']['version'] }}</span>@endif</p>
                                    <p class="fwa-muted">{{ $r['failure'] ? ($said($r['failure']) ? $bare($r['failure']) : 'It caused an error, so it was turned off. The rest of your site kept working.') : ($r['incompatible'] ?? ($e->description ?: 'Version '.$e->version)) }}</p>
                                    @foreach (array_slice($r['risks'], 0, 3) as $risk)<p class="fwx-risk">{{ $icon('warning', 16) }}<span>{{ $risk['title'] }}{{ $risk['in'] === $r['package'] ? '' : ' (in '.$risk['in'].', which it uses)' }}@if ($risk['link']) <a href="{{ $risk['link'] }}" target="_blank" rel="noopener noreferrer">Read more</a>@endif</span></p>@endforeach
                                    @if ($r['waiting'] > 0 && ! $r['running'])<p class="fwx-risk is-note">{{ $icon('user', 16) }}<span>{{ $r['waiting'] === 1 ? 'An erased account waits for this one' : $r['waiting'].' erased accounts wait for this one' }}: only its own code can delete what it kept about {{ $r['waiting'] === 1 ? 'that member' : 'them' }}. Turn it on, or remove it with its data.</span></p>@endif
                                    @if ($r['failure'] && ! $said($r['failure']))<details class="fwx-why"><summary>See the error</summary><pre class="fwx-code" dir="ltr">{{ $bare($r['failure']) }}</pre></details>@endif
                                </div>
                                <div class="fwx-do">
                                    @if ($r['newer'] && $owner)<button type="button" class="fwx-btn" wire:click="update([{{ \Illuminate\Support\Js::from($r['package']) }}])">Update</button>@endif
                                    @if ($r['settings'])<a class="fwx-btn" href="{{ $r['settings'] }}">Settings<span class="sr-only"> of {{ $e->name }}</span></a>@endif
                                    <button type="button" role="switch" class="fwx-switch" aria-checked="{{ $r['enabled'] ? 'true' : 'false' }}" aria-label="{{ $e->name }}" @disabled(! $r['enabled'] && $r['incompatible']) wire:click="{{ $r['enabled'] ? 'turnOff' : 'turnOn' }}({{ \Illuminate\Support\Js::from($e->id) }})" wire:loading.attr="disabled"><i></i></button>
                                    @if ($r['package'])
                                        {{-- CloseWatcher: Back on an Android phone closes the menu, not the page. --}}
                                        <div class="fwx-menu" x-data="{ open: false }" x-init="let w = null; $watch('open', (on) => { w?.destroy(); w = null; if (on && window.CloseWatcher) { w = new CloseWatcher(); w.onclose = () => { open = false } } })" x-on:keydown.escape="open = false; $refs.more.focus()" x-on:click.outside="open = false">
                                            <button type="button" class="fwx-more-b" x-ref="more" x-on:click="open = ! open" x-bind:aria-expanded="open" aria-label="More for {{ $e->name }}">{{ $icon('more', 20) }}</button>
                                            <div x-show="open" x-cloak>
                                                <button type="button" x-on:click="open = false" wire:click="details('{{ $r['package'] }}')">{{ $icon('info', 18) }}Details</button>
                                                @if ($owner)<button type="button" class="is-bad" x-on:click="open = false; ask({{ \Illuminate\Support\Js::from($r['package']) }}, {{ \Illuminate\Support\Js::from($e->name) }})">{{ $icon('trash', 18) }}Remove</button>@endif
                                            </div>
                                        </div>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            @endforeach
            @if ($many)
                <div class="fwa-card fwx-none" x-show="! @js(collect($rows)->map($words)->values()).some((t) => fits(t))" x-cloak role="status"><h3>None of yours fits that</h3><p class="fwa-muted">Look for it among the ones you can add.</p><button type="button" class="fwx-btn" x-on:click="$wire.set('words', find, false); $wire.show('browse')">Search in Browse</button></div>
            @endif
            </div>
            @if ($rows === [])
                <div class="fwa-card fwx-none">{{ $face('grid', '#177a4a', 'is-big') }}<h3>Add something to your community</h3><p class="fwa-muted">Badges, albums, a map of your members, another language: people write these for Forumwright, and you install them here.</p></div>
            @endif
            @if ($left !== [])
                <div class="fwa-card fwx-list"><h3 class="fwa-h fwx-top">Left behind by extensions you removed</h3>
                    @foreach ($left as $l)
                        <div class="fwx-row" wire:key="left-{{ $l['id'] }}">{{ $face('info', '#2458c6', 'is-soft') }}<div class="fwx-say"><p><b>{{ $l['name'] }}</b></p><p class="fwa-muted">Its data is still in your database, for when you install it again.@if ($l['waiting'] > 0) {{ $l['waiting'] === 1 ? 'An erased account waits for it' : $l['waiting'].' erased accounts wait for it' }}: install it again so it can delete what it kept, or delete all of its data.@endif @if ($l['folders'] !== [])Its files are in <bdi dir="ltr">{{ implode(', ', $l['folders']) }}</bdi>.@endif</p></div>
                            @if ($owner)<button type="button" class="fwx-btn is-bad" wire:click="eraseData({{ \Illuminate\Support\Js::from($l['id']) }})" data-fw-confirm-danger data-fw-confirm="Delete everything {{ $l['name'] }} saved in your database? This can’t be undone. {{ $l['folders'] === [] ? 'Pictures or other files it put on the server may stay: its developer can say where.' : 'Its files stay. You find them in '.implode(', ', $l['folders']).', and can delete them there yourself.' }}" data-fw-confirm-ok="Delete its data">Delete its data</button>@endif</div>
                    @endforeach
                </div>
            @endif
            @if ($wereOn !== [])
                <div class="fwa-card fwx-row">{{ $face('undo', '#2458c6', 'is-soft') }}<div class="fwx-say"><p><b>Everything was turned off</b></p><p class="fwa-muted">These were on before: {{ implode(', ', $wereOn) }}. Turn them on one at a time to find the one that causes trouble, or all together. They’re tried out first.</p></div>@if (! $allOff)<button type="button" class="fwx-btn" wire:click="turnAllOn">Turn them all on</button>@endif</div>
            @elseif ($safeMode && collect($rows)->contains('enabled', true))
                <div class="fwa-card fwx-row"><div class="fwx-say"><p><b>Not sure which one?</b></p><p class="fwa-muted">Turn them all off for everyone, then back on one at a time.</p></div><button type="button" class="fwx-btn is-bad" wire:click="turnAllOff">Turn all off</button></div>
            @endif
            @if (! $safeMode)
                <div class="fwa-card fwx-row">{{ $face('shield', '#2458c6', 'is-soft') }}<div class="fwx-say"><p><b>Safe mode link</b></p><p class="fwa-muted">Can’t open your site after a change? This private link opens it with every extension off, for you only. Save it somewhere safe.</p></div>
                    <div class="fwx-do"><button type="button" class="fwx-btn" x-on:click="copy({{ \Illuminate\Support\Js::from($safeModeUrl) }}, $el)">Copy link</button><a class="fwx-btn" href="{{ $safeModeUrl }}">Open safe mode</a></div></div>
            @endif
        @elseif ($screen === 'browse')
            <section class="fh good fwx-find">
                <i class="fh-glow"></i>
                <div class="fwx-now-in"><div class="fwx-now-top"><span class="fh-ico">{{ $icon('search', 28) }}</span><div><h2>Add something to your community</h2><p>Extensions from Packagist, marked by whether they work with your Forumwright {{ \Forumwright\Forumwright::version() }}.</p></div></div>
                    <label class="fwx-search">{{ $icon('search', 20) }}<span class="sr-only">Search extensions</span><input type="search" wire:model.live.debounce.500ms="words" placeholder="Search or paste a package" autocomplete="off" spellcheck="false"></label></div>
            </section>
            @if ($ready && ! ($found['none'] ?? false))<div class="fwx-tabs" role="group" aria-label="Kind">@foreach (['' => 'All'] + \Forumwright\Extensions\Catalog::KINDS as $key => $text)<button type="button" wire:click="$set('kind', '{{ $key }}')" aria-pressed="{{ $kind === $key ? 'true' : 'false' }}">{{ $text }}</button>@endforeach</div>@endif
            @if (! $ready)
                <div class="fwx-cards" aria-busy="true">@for ($i = 0; $i < 6; $i++)<div class="fwa-card fwx-card is-empty"><div class="fwx-art"></div></div>@endfor</div>
            @elseif ($found === null)
                <div class="fwa-card fwx-none">{{ $face('globe', '#a33b0d', 'is-big') }}<h3>Packagist doesn’t answer</h3><p class="fwa-muted">That’s where the list is. What you have installed keeps working.</p><button type="button" class="fwx-btn" wire:click="show('browse')">Try again</button></div>
            @elseif ($found['none'])
                <div class="fwa-card fwx-none">{{ $face('plus', '#0a6b4f', 'is-big') }}<h3>The first extensions are on their way</h3><p class="fwa-muted">Forumwright is new. When somebody publishes one, it shows up here by itself. Did somebody give you a package name? Paste it above.</p></div>
            @elseif ($cards === [])
                <div class="fwa-card fwx-none">{{ $face('search', '#2458c6', 'is-big') }}<h3>Nothing found</h3><p class="fwa-muted">Try another word, or paste the package name its developer gave you.</p></div>
            @else
                <div class="fwx-cards">
                    @foreach ($cards as $c)
                        <button type="button" class="fwa-card fwx-card" style="--c:{{ $c['color'] }}" wire:click="look('{{ $c['package'] }}')" wire:key="card-{{ $c['package'] }}">
                            <span class="fwx-art" aria-hidden="true"><i>{{ $icon($c['icon'], 34) }}</i><i>{{ $icon($c['icon'], 52) }}</i><i>{{ $icon($c['icon'], 34) }}</i></span>{{ $face($c['icon'], $c['color']) }}
                            <span class="fwx-card-in"><b>{{ $c['name'] }}</b><small>by {{ $c['by'] }}</small><span>{{ $c['about'] }}</span>
                                <span class="fwx-foot">@if (in_array($c['package'], $have, true))<span class="fwx-tag is-new">Installed</span>@elseif ($c['fits'])<span class="fwx-tag is-ok">Works with yours</span>@else<span class="fwx-tag is-wait">{{ $c['why'] }}</span>@endif<small>{{ number_format($c['downloads']) }} {{ $c['downloads'] === 1 ? 'download' : 'downloads' }}</small></span></span>
                        </button>
                    @endforeach
                </div>
                @if ($page > 1 || $more)<div class="fwx-more">@if ($page > 1)<button type="button" class="fwx-btn" wire:click="$set('page', {{ $page - 1 }})">Back</button>@endif @if ($more)<button type="button" class="fwx-btn" wire:click="$set('page', {{ $page + 1 }})">More</button>@endif</div>@endif
            @endif
        @elseif ($screen === 'one')
            <button type="button" class="fwx-back" wire:click="look('')">{{ $icon('chevron-left', 18) }}All extensions</button>
            @if (! $ready)<div class="fwa-card fwx-card is-empty"><div class="fwx-art"></div></div>
            @elseif ($card === null)<div class="fwa-card fwx-none">{{ $face('search', '#2458c6', 'is-big') }}<h3>{{ $refused ? 'We didn’t look there' : 'There’s no such extension' }}</h3><p class="fwa-muted">@if ($refused){{ $refused }}@else{{ $open }} isn’t a Forumwright extension on Packagist or in your other sources, or they don’t answer.@endif</p></div>
            @else
                <div class="fwa-card fwx-one" style="--c:{{ $card['color'] }}"><span class="fwx-art" aria-hidden="true"><i>{{ $icon($card['icon'], 56) }}</i><i>{{ $icon($card['icon'], 88) }}</i><i>{{ $icon($card['icon'], 56) }}</i></span>
                    <div class="fwx-one-top">{{ $face($card['icon'], $card['color'], 'is-big') }}<div><h2>{{ $card['name'] }}</h2><p class="fwa-muted">by {{ $card['by'] }}@if ($card['license'] !== ''), {{ $card['license'] }} license @endif</p></div></div></div>
                <div class="fwx-two is-side">
                    <div class="fwx-all">
                        <div class="fwa-card fwa-pad"><p class="fwx-lead">{{ $card['about'] ?: 'Its developer hasn’t written a description.' }}</p></div>
                        @if ($card['adds'] !== [])<div class="fwa-card fwa-pad"><h3 class="fwa-h">What it adds</h3><p class="fwa-muted">In the developer’s words</p><ul class="fwx-said">@foreach ($card['adds'] as $line)<li><span class="fwx-dot">{{ $icon('plus', 16) }}</span>{{ $line }}</li>@endforeach</ul></div>@endif
                        <div class="fwa-card fwa-pad"><h3 class="fwa-h">Members’ data</h3>@if ($card['data'] === [])<p class="fwx-p">The developer hasn’t said what it does with members’ data.</p>@else<p class="fwa-muted">In the developer’s words. Forumwright can’t check them.</p><ul class="fwx-said">@foreach ($card['data'] as $line)<li><span class="fwx-dot">{{ $icon('user', 16) }}</span>“{{ $line }}”</li>@endforeach</ul>@endif</div>
                        <div class="fwa-card fwa-pad"><h3 class="fwa-h">Before you install</h3><p class="fwx-p">An extension can read and change everything on your site, members’ data included. Forumwright doesn’t check them: install only from people you trust.</p>
                            <p class="fwx-p">It’s tried out for you alone first. If your site stops answering with it, everything is put back.</p></div>
                    </div>
                    <div class="fwx-all">
                        <div class="fwa-card fwa-pad fwx-buy">
                            <p>@if ($has)<span class="fwx-tag is-new">Installed, {{ $has['version'] }}</span>@elseif ($card['fits'])<span class="fwx-tag is-ok">Works with yours</span>@else<span class="fwx-tag is-wait">{{ $card['why'] }}</span>@endif</p>
                            @if (! $has)<button type="button" class="fwx-btn is-main" @disabled(! $card['fits'] || ! $owner) x-on:click="$refs.install.showModal()">Install</button>@endif
                            <p class="fwa-muted">{{ $owner ? 'Version '.$card['version'].($card['released'] ? ', '.\Illuminate\Support\Carbon::parse($card['released'])->isoFormat('LL') : '').'.' : 'Only an owner can install extensions.' }}</p>
                        </div>
                        <div class="fwa-card fwa-pad"><h3 class="fwa-h">Details</h3>
                            <dl class="fwx-dl"><div><dt>Works with</dt><dd dir="ltr">{{ $needs('Forumwright', $card['needs'], \Forumwright\Forumwright::version()) }}</dd></div>@if ($card['php'] !== '')<div><dt>Needs</dt><dd dir="ltr">{{ $needs('PHP', $card['php'], PHP_VERSION) }}</dd></div>@endif<div><dt>Package</dt><dd dir="ltr">{{ $card['package'] }}</dd></div></dl>
                            <div class="fwx-links">
                            @if ($card['news'])<a class="fwx-btn" href="{{ $card['news'] }}" target="_blank" rel="noopener noreferrer">What’s new</a>@endif
                            @if ($card['source'])<a class="fwx-btn" href="{{ $card['source'] }}" target="_blank" rel="noopener noreferrer">Source code</a>@endif
                            @if ($card['support'])<a class="fwx-btn" href="{{ $card['support'] }}" target="_blank" rel="noopener noreferrer">Get help</a>@endif</div></div>
                    </div>
                </div>
                <dialog class="fwx-ask" x-ref="install" aria-labelledby="fwx-ask-t" wire:ignore.self>
                    <div class="fwx-one-top">{{ $face($card['icon'], $card['color']) }}<div><h2 id="fwx-ask-t">Install {{ $card['name'] }}?</h2><p class="fwa-muted" dir="ltr">{{ $card['package'] }} {{ $card['version'] }}</p></div></div>
                    <p class="fwa-alert"><b>Only install code from people you trust.</b> An extension can read and change everything on your site, members’ data included.</p>
                    @if ($card['brings'] !== [])<p class="fwx-p">It also uses {{ implode(', ', array_slice($card['brings'], 0, 6)) }}{{ count($card['brings']) > 6 ? ' and '.(count($card['brings']) - 6).' more' : '' }}.</p>@endif
                    <div class="fwx-ask-do"><button type="button" class="fwx-btn is-main" x-on:click="$refs.install.close()" wire:click="install('{{ $card['package'] }}')">Install and turn on</button><button type="button" class="fwx-btn" x-on:click="$refs.install.close()">Cancel</button></div>
                </dialog>
            @endif
        @elseif ($screen === 'updates')
            <x-forumwright::admin.hero :hero="$hero">@if ($owner && count($rows) > 1)<button type="button" class="fh-do" wire:click="update([])">Update {{ count($rows) === 2 ? 'both' : 'all '.count($rows) }}</button>@endif
                @if ($rows === [] && $canLook)<button type="button" class="fh-do" wire:click="lookAgain" @if ($this->soon > 0) disabled wire:poll.{{ $this->soon }}s="lookAgain" wire:key="soon-{{ $this->soon }}" @endif wire:loading.attr="disabled" wire:target="lookAgain, load, show"><span wire:loading.remove wire:target="lookAgain">Look again</span><span wire:loading wire:target="lookAgain">Looking…</span></button>@endif</x-forumwright::admin.hero>
            @if ($rows !== [])
                <div class="fwa-card fwx-list">
                    @foreach ($rows as $r)
                        <div class="fwx-row" wire:key="up-{{ $r['ext']->id }}">{{ $face($r['ext']->icon, $r['ext']->color) }}<div class="fwx-say"><p><b>{{ $r['ext']->name }}</b> <span class="fwa-muted">{{ $r['ext']->version }}</span> <span class="fwx-turn">{{ $icon('arrow-right', 15) }}</span> <b class="fwx-to">{{ $r['newer']['version'] }}</b></p><p class="fwa-muted">by {{ $r['newer']['by'] }}{{ $r['newer']['released'] ? ', '.\Illuminate\Support\Carbon::parse($r['newer']['released'])->isoFormat('LL') : '' }}</p></div>
                            @if ($r['newer']['news'])<a class="fwx-btn" href="{{ $r['newer']['news'] }}" target="_blank" rel="noopener noreferrer">What’s new</a>@endif
                            @if ($owner)<button type="button" class="fwx-btn" wire:click="update([{{ \Illuminate\Support\Js::from($r['package']) }}])">Update</button>@endif</div>
                    @endforeach
                </div>
            @endif
            @if ($rows !== [])
                <div class="fwa-card fwx-row"><div class="fwx-say"><p class="fwa-muted" role="status">{{ $looked }}</p></div><button type="button" class="fwx-btn" wire:click="lookAgain" @if ($this->soon > 0) disabled wire:poll.{{ $this->soon }}s="lookAgain" wire:key="soon-{{ $this->soon }}" @endif wire:loading.attr="disabled" wire:target="lookAgain, load, show"><span wire:loading.remove wire:target="lookAgain">Look again</span><span wire:loading wire:target="lookAgain">Looking…</span></button></div>
            @endif
            @if ($lately !== [])
                <div class="fwa-card fwx-list"><h3 class="fwa-h fwx-top">Lately</h3>
                    <ol class="fwx-steps">@foreach ($lately as $i => $l)<li class="is-done"><span class="fwx-dot">{{ $icon($l['ok'] ? 'check' : 'undo', 16) }}</span><div><b>{{ $l['what'] }}</b><small>{{ $l['when'] }}</small></div>@if ($canUndo && $owner && $i === array_search(true, array_column($lately, 'ok'), true))<button type="button" class="fwx-btn" wire:click="undoLast" data-fw-confirm="Go back to the extensions you had before the last change? What members made with them stays." data-fw-confirm-ok="Undo it">Undo</button>@endif</li>@endforeach</ol></div>
            @endif
            <div class="fwa-card fwx-row"><div class="fwx-say"><p><b>Forumwright itself</b></p><p class="fwa-muted">It has its own signed updates. Extensions never change it.</p></div><a class="fwx-btn" href="{{ \Forumwright\Admin\Pages\Updates::getUrl() }}">Go to Updates</a></div>
        @elseif ($screen === 'server')
            <x-forumwright::admin.hero :hero="$hero"><button type="button" class="fh-do" wire:click="load" wire:loading.attr="disabled">Check again</button></x-forumwright::admin.hero>
            @if ($lines !== [])<ul class="fwa-card fwx-steps">@foreach ($lines as [$how, $what, $more])<li @class(['is-done' => $how === 'ok', 'is-wait' => $how === 'note', 'is-bad' => $how === 'bad'])><span class="fwx-dot">{{ $icon(['ok' => 'check', 'note' => 'warning', 'bad' => 'close'][$how], 16) }}</span><div><b>{{ $what }}</b><small>{{ $more }}</small></div></li>@endforeach</ul>@endif
            <div class="fwa-card fwa-pad">
                <h3 class="fwa-h">Other sources</h3>
                <p class="fwa-muted">Bought an extension, or keep your own private ones? Add where they come from. Its key is stored encrypted and only goes there.</p>
                @foreach ($sources as $s)
                    <div class="fwx-src" wire:key="src-{{ $s['id'] }}">{{ $face('lock', '#2458c6', 'is-soft') }}<div class="fwx-say"><p><b dir="ltr">{{ preg_replace('~^https?://~', '', $s['url']) }}</b></p><p class="fwa-muted">{{ $s['key'] === '' ? 'No key' : ($s['readable'] ? 'Key saved, hidden' : 'Key saved, but it can’t be read') }}. For {{ implode(', ', $s['vendors']) }}.</p>@if (! $s['readable'])<p class="fwx-risk">{{ $icon('warning', 16) }}<span>This site’s APP_KEY changed since you saved it. Enter the key again; until then nothing can be installed or updated from there.</span></p>@endif</div>@if ($owner && ! $s['readable'])<button type="button" class="fwx-btn is-main" wire:click="keyAgain('{{ $s['id'] }}')">Enter the key again</button>@endif @if ($owner)<button type="button" class="fwx-btn" wire:click="removeSource('{{ $s['id'] }}')" data-fw-confirm="Remove this source? What you installed from it stays, without updates. Its key is deleted." data-fw-confirm-ok="Remove">Remove</button>@endif</div>
                @endforeach
                @if ($owner && ! $adding)<button type="button" class="fwx-btn fwx-add" wire:click="$set('adding', true)">Add a source</button>
                @elseif ($adding)
                    <form class="fwx-form" wire:submit="addSource">
                        <div class="fwa-field"><label for="src-url">Address</label><input id="src-url" type="url" dir="ltr" wire:model="source.url" placeholder="https://packages.example.com" required></div>
                        <div class="fwa-field"><label for="src-v">Vendor names</label><input id="src-v" type="text" dir="ltr" wire:model="source.vendors" autocapitalize="none" spellcheck="false" aria-describedby="src-vh" required><p class="fwa-muted" id="src-vh">The part before the slash: for northlight/badges it’s northlight. Only these can come from there, and from nowhere else.</p></div>
                        <div class="fwa-field"><label for="src-u">User name</label><input id="src-u" type="text" dir="ltr" wire:model="source.user" autocapitalize="none" autocomplete="off" aria-describedby="src-uh"><p class="fwa-muted" id="src-uh">Often your email address. Leave it empty if you only got a key.</p></div>
                        <div class="fwa-field"><label for="src-k">Key</label><input id="src-k" type="password" dir="ltr" wire:model="source.key" autocomplete="new-password"></div>
                        @error('source')<p class="fwa-error" role="alert">{{ $message }}</p>@enderror
                        <div class="fwx-ask-do"><button type="submit" class="fwx-btn is-main" wire:loading.attr="disabled">Try it and save</button><button type="button" class="fwx-btn" wire:click="$set('adding', false)">Cancel</button></div>
                    </form>
                @endif
            </div>
        @endif

        @if ($owner)
        <dialog class="fwx-ask" x-ref="remove" aria-labelledby="fwx-rm-t" wire:ignore>
            <h2 id="fwx-rm-t">Remove <span x-ref="removeName"></span>?</h2>
            <p class="fwx-p">Its pages go. What members made with it can stay in your database, for when you install it again.</p>
            <label class="fwx-check"><input type="checkbox" x-ref="withData"><span>Also delete everything it saved. This can’t be undone.</span></label>
            <div class="fwx-ask-do"><button type="button" class="fwx-btn is-bad" x-on:click="$refs.remove.close(); $wire.remove($refs.remove.dataset.package, $refs.withData.checked)">Remove</button><button type="button" class="fwx-btn" x-on:click="$refs.remove.close()">Cancel</button></div>
        </dialog>
        @endif
    </div>
</div>
</x-filament-panels::page>
@script
<script>
    Alpine.data('fwExtensions', (o) => ({
        busy: o.working, title: 'One moment', at: 0, says: '', packages: [], took: [], since: Date.now(), quiet: 0,
        steps: [['Choosing the versions', 'What fits with your Forumwright and your other extensions'], ['Downloading', 'Checked, and put beside Forumwright’s own files'], ['Trying it out, only for you', 'Visitors still have everything as it was'], ['Database and switch', 'With a backup first when tables change'], ['Checking your site', 'If a page doesn’t answer, everything is put back']],
        init() { const t = sessionStorage.getItem('fw-extension-change'); if (o.working) { this.title = this.$root.querySelector('.fwx-now h2').textContent; t ? this.run(t) : this.wait(); } },
        wait() { this.says = 'Another page is doing this. It goes on here if that one is closed.'; this.busy && this.$wire.carryOn(); setTimeout(() => this.busy && ! this.token && this.wait(), 6000); },
        async run(token) {
            if (this.token) { return; }
            this.token = token; this.busy = true; sessionStorage.setItem('fw-extension-change', token);
            const names = { install: 'Installing', update: 'Updating', remove: 'Removing', 'turn-on': 'Turning on', 'undo-last': 'Undoing the last change', rebuild: 'Building again', 'erase-data': 'Deleting what was left of' };
            const order = { resolve: 0, fetch: 1, autoload: 1, try: 2, apply: 3, check: 4, done: 5 };
            for (let start = Date.now(); ;) {
                let r = null;
                try { r = await fetch(o.next, { method: 'POST', credentials: 'omit', headers: { 'Content-Type': 'application/x-www-form-urlencoded', Accept: 'application/json' }, body: new URLSearchParams({ token }) }); } catch { /* no answer: ask again */ }
                if (r?.status === 404) { break; }
                let job = null;
                try { job = r?.ok ? await r.json() : null; } catch { /* not ours: a page of the host's */ }
                if (! job) { this.quiet++; this.says = this.quiet > 3 ? 'Your server takes its time. Still trying…' : this.says; await new Promise((d) => setTimeout(d, 3000)); continue; }
                this.quiet = 0;
                if (['done', 'failed', 'none'].includes(job.phase)) { break; }
                const to = order[job.phase] ?? this.at;
                for (let i = this.at; i < to; i++) { this.took[i] = i === this.at ? Math.max(1, Math.round((Date.now() - this.since) / 1000)) : 1; }
                if (to !== this.at) { this.since = Date.now(); this.at = to; }
                this.packages = job.packages; this.title = `${names[job.kind] ?? ''} ${job.names.join(', ')}`;
                this.says = job.phase === 'undo' ? 'Something didn’t work. Putting everything back. You can close this page: your site opens again by itself when it’s done.' : `Step ${this.at + 1} of 5, ${((n) => n === 1 ? '1 second' : n + ' seconds')(Math.round((Date.now() - start) / 1000))} so far` + (job.phase === 'fetch' && job.packages.length > 1 ? `, ${job.fetched} of ${job.packages.length} downloaded` : '');
                if (job.waits) { this.says = 'Something didn’t work, and putting everything back takes longer than your server gives a page. Your cron job finishes it, in a few minutes. You can close this page. Your site opens again by itself when it’s done.'; await new Promise((d) => setTimeout(d, 5000)); continue; }
                if (job.busy) { await new Promise((d) => setTimeout(d, 1500)); }
            }
            sessionStorage.removeItem('fw-extension-change');
            location.href = o.home;
        },
        ask(name, title) { this.$refs.remove.dataset.package = name; this.$refs.removeName.textContent = title; this.$refs.withData.checked = false; this.$refs.remove.showModal(); },
        async copy(text, el) { try { await navigator.clipboard.writeText(text); const was = el.textContent; el.textContent = 'Copied'; setTimeout(() => (el.textContent = was), 2000); } catch { prompt('Copy this link:', text); } },
    }));
</script>
@endscript
