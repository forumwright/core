<x-filament-panels::page>
    @php
    @endphp
    <div class="fwa fwa-bsky fwa-mail">
    @if ($onSetup)
        <x-forumwright::admin.hero :hero="$hero">
            @if ($works && ! $passed)<button type="button" class="fh-do" wire:click="cancelChange">Cancel</button>@endif
        </x-forumwright::admin.hero>
        <div class="fwa-bsky-cols">
            <div class="fwa-stack">
                @if (! $isOwner)
                <section class="fwa-card fwa-bsky-pad">
                    <h3>The owner sets this up</h3>
                    <p class="fwa-bsky-say">Every password email goes through the mail server, so only the owner of this community can choose it.</p>
                </section>
                @else
                <section class="fwa-card fwa-bsky-pad">
                    <h3 id="mail-how">How should we send?</h3>
                    <div class="fwa-mail-tiles" role="group" aria-labelledby="mail-how">
                        @foreach ($services as $key => [$label, $letter, $bg, $fg, $say])
                            <button type="button" wire:click="pick('{{ $key }}')" aria-pressed="{{ $service === $key ? 'true' : 'false' }}" wire:key="svc-{{ $key }}">
                                <span class="fwa-mail-badge" aria-hidden="true" style="background:{{ $bg }};color:{{ $fg }}">{{ $letter }}</span>
                                <span><b>{{ $label }}</b><small>{{ $say }}</small></span>
                            </button>
                        @endforeach
                    </div>
                </section>
                <form wire:submit="saveSetup" class="fwa-card fwa-bsky-pad" autocomplete="off">
                    <h3>{{ $services[$service][0] }} @if ($service !== 'log')<span class="fwa-muted">kept encrypted</span>@endif</h3>
                    @if ($service === 'log')
                        <p class="fwa-bsky-say">New members can’t confirm their address, and nobody can reset a password, until you pick a way to send.</p>
                    @else
                        @php $port = in_array($service, ['smtp', 'postmark', 'mailgun', 'ses'], true); $keep = $keeps ? 'Saved. Leave empty to keep it.' : ''; @endphp
                        <div class="fwa-mail-fields">
                            @if ($service === 'smtp')
                                <div class="fwa-field is-wide"><label for="m-host">Server</label><input id="m-host" type="text" wire:model.blur="host" placeholder="smtp.your-host.com" maxlength="255" autocapitalize="none" spellcheck="false" dir="ltr"></div>
                            @elseif ($service === 'mailwright')
                                <div class="fwa-field is-all"><label for="m-host">Address of your Mailwright</label><input id="m-host" type="url" wire:model.blur="host" placeholder="https://mail.your-site.com" maxlength="255" dir="ltr"></div>
                            @elseif ($service === 'mailgun')
                                <div class="fwa-field is-wide"><label for="m-region">Region</label><select id="m-region" wire:model.live="region"><option value="us">United States</option><option value="eu">Europe</option></select></div>
                            @elseif ($service === 'ses')
                                <div class="fwa-field is-wide"><label for="m-region">Region</label><select id="m-region" wire:model.live="region">@foreach ($regions as $r)<option value="{{ $r }}">{{ $r }}</option>@endforeach</select></div>
                            @elseif ($service === 'postmark')
                                <div class="fwa-field is-wide"><label for="m-secret">Server API token</label><input id="m-secret" type="password" wire:model="secret" placeholder="{{ $keep }}" autocomplete="new-password" maxlength="1000" dir="ltr"></div>
                            @endif
                            @if ($port)<div class="fwa-field"><label for="m-port">Port</label><input id="m-port" type="text" inputmode="numeric" wire:model="port" maxlength="5" dir="ltr"></div>@endif
                            @if ($port && $service !== 'postmark')
                                <div class="fwa-field is-half"><label for="m-user">{{ $service === 'smtp' ? 'Username' : 'SMTP username' }}</label><input id="m-user" type="text" wire:model.blur="username" autocomplete="off" maxlength="255" autocapitalize="none" spellcheck="false" dir="ltr"></div>
                                <div class="fwa-field is-half"><label for="m-secret">{{ $service === 'smtp' ? 'Password' : 'SMTP password' }}</label><input id="m-secret" type="password" wire:model="secret" placeholder="{{ $keep }}" autocomplete="new-password" maxlength="1000" dir="ltr"></div>
                            @elseif ($service === 'mailwright')
                                <div class="fwa-field is-all"><label for="m-secret">Site key</label><input id="m-secret" type="password" wire:model="secret" placeholder="{{ $keep }}" autocomplete="new-password" maxlength="1000" dir="ltr"></div>
                            @endif
                            <div class="fwa-field is-half"><label for="m-from">From address</label><input id="m-from" type="email" wire:model="fromAddress" placeholder="hello@your-site.com" maxlength="255" dir="ltr"></div>
                            <div class="fwa-field is-half"><label for="m-name">From name</label><input id="m-name" type="text" wire:model="fromName" maxlength="120"></div>
                        </div>
                        <p class="fwa-bsky-say">@switch($service)
                            @case('smtp') Your host’s help pages list these under “email client settings” or “SMTP”. Port 587 or 465. @break
                            @case('postmark') In Postmark: Servers → your server → API Tokens. If your host blocks port 587, use 2525. @break
                            @case('mailgun') In Mailgun: Sending → Domain settings → SMTP credentials. If your host blocks port 587, use 2525. @break
                            @case('ses') In the SES console: SMTP settings → Create SMTP credentials. It isn’t your AWS access key. @break
                            @case('mailwright') In Mailwright: Server admin → Site senders. The key must cover your From address. @break
                        @endswitch</p>
                    @endif
                    @error('setup')<p class="fwa-error" role="alert">{{ $message }}</p>@enderror
                    <div class="fwa-mail-row">
                        <button type="submit" class="fwa-mail-btn" wire:loading.attr="disabled" wire:target="saveSetup,sendTest">Save</button>
                        @if ($chosen && $envSends)<button type="button" class="fwa-mail-btn is-line" wire:click="useServerSettings">Use the server’s own settings</button>@endif
                    </div>
                </form>
                @endif
            </div>
            <div class="fwa-stack">
                @if ($isOwner ? $service !== 'log' : $goes === 'real')
                    <section class="fwa-card fwa-bsky-pad">
                        <h3>Send a test</h3>
                        @if ($steps === [])
                            <p class="fwa-bsky-say">Sends one email to {{ $me->email }}, and shows every step it took.</p>
                        @else
                            @include('forumwright::admin.email-steps')
                        @endif
                        @if ($passed)
                            <button type="button" class="fwa-mail-btn is-wide" wire:click="checkDomain" wire:loading.attr="disabled"><span wire:loading.remove wire:target="checkDomain">Check your domain</span><span wire:loading wire:target="checkDomain">Checking…</span></button>
                        @endif
                        <button type="button" class="fwa-mail-btn is-wide {{ $passed ? 'is-line' : '' }}" wire:click="sendTest" wire:loading.attr="disabled" wire:target="sendTest"><span wire:loading.remove wire:target="sendTest">{{ $steps === [] ? 'Send me a test' : ($passed ? 'Send another' : 'Try again') }}</span><span wire:loading wire:target="sendTest">Sending…</span></button>
                    </section>
                @endif
                @if ($isOwner)
                <section class="fwa-card fwa-bsky-pad">
                    <h3>Which one?</h3>
                    <p class="fwa-bsky-say">Your web host’s mail is fine to begin with. A sending service gets more into the inbox, and tells us when an address stops working, so we can stop writing to it.</p>
                </section>
                @endif
            </div>
        </div>
    @else
        @php
            $max = max(1, ...array_column($sum['days'], 'n'));
            $kinds = ['digest' => 'Digests', 'replies' => 'Replies and mentions', 'messages' => 'Messages', 'account' => 'Sign-up and passwords'] + ($sum['kinds']['other'] > 0 ? ['other' => 'Everything else'] : []);
            $most = max(1, ...array_values($sum['kinds']));
        @endphp
        <x-forumwright::admin.hero :hero="$hero">
            <button type="button" class="fh-do" wire:click="sendTest" wire:loading.attr="disabled" wire:target="sendTest"><span wire:loading.remove wire:target="sendTest">Send me a test</span><span wire:loading wire:target="sendTest">Sending…</span></button>
        </x-forumwright::admin.hero>
        @if ($rest)@include('forumwright::admin.email-rest')
        @elseif ($failing)<p class="fwa-alert" role="alert"><b>The last email didn’t leave, {{ \Illuminate\Support\Carbon::parse($failing['at'])->diffForHumans() }}.</b> @if ($failing['brake'] ?? false) Nearly every address was refused, {{ \Forumwright\Mail\Delivery::BRAKE }} of the last {{ \Forumwright\Mail\Delivery::LOOK_BACK }}. That usually means something is wrong with your mail account, not with their addresses, so we haven’t stopped emailing any of them. @endif The server said: {{ $failing['said'] }}</p>@endif
        <div class="fwa-bsky-cols">
            <div class="fwa-stack">
                <section class="fwa-card fwa-bsky-pad">
                    <h3>Sent each day <span class="fwa-muted fwa-mail-axis" style="display:inline"><span class="is-wide">last 30 days</span><span class="is-phone">last 18 days</span></span></h3>
                    <div class="fwa-mail-days" role="img" aria-label="{{ number_format($sum['sent']) }} emails sent in the last 30 days, {{ number_format(collect($sum['days'])->last()['n']) }} today">
                        @foreach ($sum['days'] as $d)<span title="{{ \Illuminate\Support\Carbon::parse($d['day'])->isoFormat('MMM D') }}: {{ number_format($d['n']) }}"><i style="height:{{ $d['n'] > 0 ? max(4, (int) round(100 * $d['n'] / $max)) : 0 }}%"></i></span>@endforeach
                    </div>
                    <p class="fwa-mail-axis" aria-hidden="true"><span class="is-wide">{{ \Illuminate\Support\Carbon::parse($sum['days'][0]['day'])->isoFormat('MMM D') }}</span><span class="is-phone">{{ \Illuminate\Support\Carbon::parse($sum['days'][12]['day'])->isoFormat('MMM D') }}</span><span>Today</span></p>
                    @if ($sum['sent'] === 0)<p class="fwa-bsky-say">Counting starts now: emails from before this was added aren’t in here.</p>@endif
                </section>
                <section class="fwa-card fwa-bsky-pad">
                    <h3>We stopped emailing <span class="fwa-muted">{{ trans_choice('{0} nobody|{1} 1 member|[2,*] :count members', $stoppedCount, ['count' => number_format($stoppedCount)]) }}</span></h3>
                    <p class="fwa-bsky-say">Sending to addresses that bounce gets a whole site blocked. They still get everything on the site, and we ask them for a new address.</p>
                    @if ($stoppedCount > 0)
                        <ul class="fwa-mail-people">
                            @foreach ($stopped as $u)
                                <li wire:key="stop-{{ $u->id }}">
                                    <span class="fwa-mail-face">@include('forumwright::partials.avatar', ['user' => $u, 'size' => 40])</span>
                                    <div><a href="{{ \Forumwright\Admin\Resources\Members\MembersResource::getUrl('view', ['record' => $u]) }}"><b>{{ $u->display_name }}</b></a><span class="fwa-muted"><bdi dir="ltr">{{ $u->email }}</bdi> · {{ $u->email_problem_at?->diffForHumans() }}</span></div>
                                    <span class="fwa-mail-why {{ $u->email_problem === 'gone' ? 'is-bad' : '' }}" @if ($u->email_problem_said) title="{{ $u->email_problem_said }}" @endif>{{ $u->email_problem === 'gone' ? 'The mailbox doesn’t exist' : ($u->email_problem_kind === 'digest' ? 'Marked a digest as spam' : 'Marked an email as spam') }}</span>
                                    <button type="button" class="fwa-mail-btn is-line is-small" wire:click="emailAgain({{ $u->id }})" wire:loading.attr="disabled" aria-label="Try again: {{ $u->display_name }}">Try again</button>
                                </li>
                            @endforeach
                        </ul>
                        @if ($stoppedCount > $stopped->count())<button type="button" class="fwa-mail-btn is-line is-small" wire:click="showMore">Show more</button>@endif
                    @endif
                </section>
                <section class="fwa-card fwa-bsky-pad">
                    <h3>Will it reach the inbox? @if (is_array($inbox))<span class="fwa-muted">checked {{ \Illuminate\Support\Carbon::parse($inbox['at'])->isAfter(now()->subMinute()) ? 'just now' : \Illuminate\Support\Carbon::parse($inbox['at'])->diffForHumans() }}</span>@endif</h3>
                    @if (! is_array($inbox))
                        <p class="fwa-bsky-say">Gmail, Outlook and the rest look for three records on your domain before they trust an email. We look them up and show you what to add.</p>
                    @elseif ($inbox['note'])
                        <p class="fwa-bsky-say">{{ $inbox['note'] }}</p>
                    @else
                        <ul class="fwa-mail-dns">
                            @foreach ($inbox['rows'] as $r)
                                <li wire:key="dns-{{ $r['key'] }}">
                                    <div class="fwa-mail-dns-top"><div><b>{{ $r['name'] }}</b><p>{{ $r['text'] }}</p></div><span class="fwa-mail-why {{ $r['state'] === 'good' ? 'is-ok' : '' }}">{{ ['good' => 'Good', 'add' => 'Add this', 'check' => 'Look at this', 'ask' => 'Can’t tell yet'][$r['state']] ?? 'Look at this' }}</span></div>
                                    @if ($r['record'] ?? null)
                                        <div class="fwa-mail-record">In your domain’s DNS, {{ $r['state'] === 'add' ? 'add a' : 'change the' }} <b>{{ $r['record']['type'] }}</b> record named <b dir="ltr">{{ $r['record']['name'] }}</b> {{ $r['state'] === 'add' ? 'with' : 'to' }} this value:
                                            <div x-data="{ done: false }"><code dir="ltr">{{ $r['record']['value'] }}</code><button type="button" class="fwa-mail-btn is-line is-small" x-on:click="navigator.clipboard?.writeText(@js($r['record']['value'])).then(() => { done = true; setTimeout(() => done = false, 1800) })"><span x-show="! done">Copy</span><span x-show="done" x-cloak role="status">Copied</span></button></div></div>
                                    @endif
                                    @if ($isOwner && $r['key'] === 'dkim' && $r['state'] !== 'good')
                                        <form wire:submit="saveSelector" class="fwa-mail-record fwa-field"><label for="m-selector">Name of the key</label>
                                            <div><input id="m-selector" type="text" wire:model="selector" placeholder="like s1 or google" maxlength="80" autocapitalize="none" spellcheck="false" dir="ltr"><button type="submit" class="fwa-mail-btn is-line is-small">Look again</button></div>
                                            @error('selector')<p class="fwa-error">{{ $message }}</p>@enderror</form>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    <button type="button" class="fwa-mail-btn {{ is_array($inbox) ? 'is-line' : '' }}" wire:click="checkInbox" wire:loading.attr="disabled" wire:target="checkInbox"><span wire:loading.remove wire:target="checkInbox">{{ is_array($inbox) ? 'Check again' : 'Check now' }}</span><span wire:loading wire:target="checkInbox">Checking…</span></button>
                </section>
            </div>
            <div class="fwa-stack">
                @if ($steps !== [])
                    <section class="fwa-card fwa-bsky-pad"><h3>Your test</h3>@include('forumwright::admin.email-steps')</section>
                @endif
                <section class="fwa-card fwa-bsky-pad">
                    @php $s = $services[$setup['service']]; @endphp
                    <h3>Sending through</h3>
                    <div class="fwa-mail-through">
                        <span class="fwa-mail-badge" aria-hidden="true" style="background:{{ $s[2] }};color:{{ $s[3] }}">{{ $s[1] }}</span>
                        <div><b>{{ $name }}</b><span class="fwa-muted">{{ $canReport ? 'Bounce reports: '.($reportsOn ? 'on' : 'off') : ($setup['host'] !== '' ? $setup['host'] : 'Set in the server’s .env file') }}</span></div>
                    </div>
                    @if ($canReport && ! $reportsOn && $isOwner)
                        @if ($automatic)
                            <p class="fwa-bsky-say">Turn them on, and {{ $name }} tells us when an address stops working.</p>
                            <button type="button" class="fwa-mail-btn is-wide" wire:click="turnOnReports" wire:loading.attr="disabled" wire:target="turnOnReports"><span wire:loading.remove wire:target="turnOnReports">Turn on bounce reports</span><span wire:loading wire:target="turnOnReports">One moment…</span></button>
                        @elseif ($reportUrl)
                            <div class="fwa-mail-record">
                                @if ($setup['service'] === 'mailgun') To get bounce reports: in Mailgun, open Sending → Webhooks and add this address for <b>Permanent failure</b> and <b>Spam complaints</b>. @else To get bounce reports: in Amazon SNS, make a topic and subscribe this address to it (HTTPS). Then in SES, open your domain → Notifications, pick that topic for <b>Bounce</b> and <b>Complaint</b>, and tick “Include original email headers”. @endif It says “on” after the first report.
                                <div x-data="{ done: false }"><code dir="ltr">{{ $reportUrl }}</code><button type="button" class="fwa-mail-btn is-line is-small" x-on:click="navigator.clipboard?.writeText(@js($reportUrl)).then(() => { done = true; setTimeout(() => done = false, 1800) })"><span x-show="! done">Copy</span><span x-show="done" x-cloak role="status">Copied</span></button></div>
                            </div>
                        @endif
                    @elseif (! $canReport)
                        <p class="fwa-bsky-say">We learn about a bad address only when this server refuses it while we’re sending. A sending service reports the rest.</p>
                    @endif
                    @if ($isOwner)<button type="button" class="fwa-mail-btn is-line is-wide" wire:click="change">Change</button>
                    @else<p class="fwa-bsky-say">Every password email goes through here, so only the owner of this community can change it.</p>@endif
                </section>
                @livewire('forumwright.admin.by-email')
                <section class="fwa-card fwa-bsky-pad">
                    <h3>What we sent <span class="fwa-muted">last 30 days</span></h3>
                    <ul class="fwa-bsky-bars">
                        @foreach ($kinds as $k => $label)
                            <li><span>{{ $label }}<b>{{ number_format($sum['kinds'][$k]) }}</b></span><i aria-hidden="true"><i style="width: {{ $sum['kinds'][$k] > 0 ? max(3, (int) round(100 * $sum['kinds'][$k] / $most)) : 0 }}%"></i></i></li>
                        @endforeach
                    </ul>
                </section>
            </div>
        </div>
    @endif
    </div>
</x-filament-panels::page>
