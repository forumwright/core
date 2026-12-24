<section class="fwa-card fwa-bsky-pad" aria-labelledby="in-h" @if ($coming) wire:poll.5s="look" @endif>
    <h3 id="in-h">By email <span class="fwa-muted">{{ $in['source'] === '' ? '' : 'last 30 days' }}</span></h3>
    @if ($editing)
        <form wire:submit="save" class="fwa-in-form">
            <div class="fwa-field"><label for="in-source">Where do replies arrive?</label>
                <select id="in-source" wire:model.live="source">@foreach ($sources as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select></div>
            @if ($source === 'imap')
                <p class="fwa-bsky-say" style="margin:0">Make a mailbox just for this at your host, such as reply@yourforum.com. We look in it every minute, and take a reply out once it’s handled.</p>
                <div class="fwa-in-two">
                    <div class="fwa-field"><label for="in-host">Mail server</label><input id="in-host" type="text" wire:model="host" placeholder="imap.example.com" maxlength="255" autocapitalize="none" spellcheck="false" dir="ltr"></div>
                    <div class="fwa-field"><label for="in-port">Port</label><input id="in-port" type="text" inputmode="numeric" wire:model="port" maxlength="5" dir="ltr"></div>
                </div>
                <div class="fwa-field"><label for="in-user">Username</label><input id="in-user" type="text" wire:model="username" maxlength="255" autocapitalize="none" autocomplete="off" spellcheck="false" dir="ltr"></div>
                <div class="fwa-field"><label for="in-pass">Password</label><input id="in-pass" type="password" wire:model="secret" maxlength="1000" autocomplete="new-password" dir="ltr" @if ($in['source'] === 'imap' && $in['secret'] !== '') placeholder="Saved. Leave empty to keep it" @endif></div>
            @elseif ($source === 'mailwright')
                <p class="fwa-bsky-say" style="margin:0">In Mailwright, open Server admin → Inbound, add a route for your reply address (one that isn’t a mailbox already), and give this site’s key the inbound:read permission.</p>
                <div class="fwa-field"><label for="in-host">Mailwright’s address</label><input id="in-host" type="text" inputmode="url" wire:model="host" placeholder="https://mail.example.com" maxlength="255" autocapitalize="none" spellcheck="false" dir="ltr"></div>
                <div class="fwa-field"><label for="in-pass">Key</label><input id="in-pass" type="password" wire:model="secret" maxlength="1000" autocomplete="new-password" dir="ltr" @if ($in['source'] === 'mailwright' && $in['secret'] !== '') placeholder="Saved. Leave empty to keep it" @elseif ($sendsWith === 'mailwright') placeholder="Empty uses the key you send with" @endif></div>
            @elseif ($source === 'postmark' && $sendsWith === 'postmark')
                <p class="fwa-bsky-say" style="margin:0">You already send through Postmark, so this takes one click. Replies go to an address Postmark gives you, and nothing changes in your DNS.</p>
                <button type="button" class="fwa-mail-btn is-wide" wire:click="connectPostmark" wire:loading.attr="disabled" wire:target="connectPostmark"><span wire:loading.remove wire:target="connectPostmark">Connect Postmark</span><span wire:loading wire:target="connectPostmark">One moment…</span></button>
                <p class="fwa-bsky-say" style="margin:0">Or set it up yourself:</p>
            @endif
            @if ($url)
                <div class="fwa-mail-record">
                    @if ($source === 'postmark') In Postmark, open your server’s Default Inbound Stream → Settings, and paste this as the webhook. The address on that page goes below.
                    @elseif ($source === 'mailgun') In Mailgun, open Receiving → Create route. Pick <b>Match recipient</b> with your reply address and <b>.*</b> after its name (<bdi dir="ltr">reply.*@yourforum.com</bdi>), then <b>Forward</b> to this address.
                    @else In Amazon SNS, make a topic and subscribe this address to it (HTTPS). Then in SES, open Email receiving, and add a rule for your domain that <b>publishes to that topic</b>, with <b>Base64</b> encoding. Amazon passes on emails up to 150 KB this way, so large pictures won’t arrive. @endif
                    @include('forumwright::admin.copy', ['value' => $url])
                </div>
            @endif
            <div class="fwa-field"><label for="in-address">Reply address</label><input id="in-address" type="email" wire:model="address" placeholder="reply@yourforum.com" maxlength="190" autocapitalize="none" spellcheck="false" dir="ltr">
                <small>Each email gets its own version of it, like <bdi dir="ltr">reply+k3f9@yourforum.com</bdi>. Your mail server has to accept those; most do, and a test shows it.</small></div>
            @error('in')<p class="fwa-error" role="alert">{{ $message }}</p>@enderror
            <div class="fwa-mail-row" style="margin-top:0">
                <button type="submit" class="fwa-mail-btn" wire:loading.attr="disabled" wire:target="save"><span wire:loading.remove wire:target="save">Save and test</span><span wire:loading wire:target="save">Trying it…</span></button>
                <button type="button" class="fwa-mail-btn is-line" wire:click="cancel">Cancel</button>
            </div>
        </form>
    @elseif ($in['source'] === '')
        <div class="fwa-in-row"><div>
            <div class="fwa-in-name"><b>Reply to a discussion</b></div>
            <p>Members answer a notification from their inbox. It takes a mailbox, or a service that passes email on.</p>
        </div></div>
        <div class="fwa-in-row"><div>
            <div class="fwa-in-name"><b>Start a discussion</b><span class="fwa-in-pro">Pro</span></div>
            <p>Write to the community’s address, or a tag’s own.</p>
        </div></div>
        @if ($isOwner)<button type="button" class="fwa-mail-btn is-wide" style="margin-top:16px" wire:click="edit">Set it up</button>
        @else<p class="fwa-bsky-say">Only the owner of this community can set this up.</p>@endif
    @else
        @if ($look && $look['wrong'])
            <p class="fwa-in-state is-bad" role="alert"><span><b>Replies aren’t coming in.</b> {{ $look['wrong'] }}</span></p>
        @endif
        @if ($stuck > 0)
            <p class="fwa-in-state is-bad" role="status"><span><b>{{ $stuck === 1 ? 'One email went wrong here.' : number_format($stuck).' emails went wrong here.' }}</b> We try again for a day, and leave the original where it is. Everything else comes in as usual. Why is in the site’s log.</span></p>
        @endif
        @if ($coming)
            <p class="fwa-in-state" role="status"><span class="fwa-mail-why">Testing</span><span>We wrote to your reply address and we’re waiting for it to come back. This can take a minute or two.</span></p>
        @elseif ($test && $test['arrived'] === null)
            <div class="fwa-in-state is-bad" role="status"><span><b>The test didn’t come back.</b> @if ($in['source'] === 'imap') Does this mailbox also accept addresses with a plus sign, such as <bdi dir="ltr">{{ \Illuminate\Support\Str::before($in['address'], '@') }}+test@…</bdi>? Look in its spam folder too. @else Check the address and the route at {{ $sources[$in['source']] }}. @endif</span></div>
        @elseif ($test && $in['source'] === 'imap' && $in['server'] === '' && $isOwner)
            <div class="fwa-mail-record"><b>Replies arrive.</b> Your mail server didn’t say who really sent our test, so everything that comes in waits for its member to say “yes, that was me”. Many servers don’t check mail that starts and ends with them, so this can be normal when the site sends through the same one. If you change something there, test again.</div>
        @elseif ($test && in_array($in['source'], \Forumwright\Mail\Inbound\MailIn::HEADERS, true) && $in['server'] === '')
            <div class="fwa-mail-record"><b>Replies arrive.</b> One thing left: {{ $sources[$in['source']] }} didn’t say who really sent our test, so every reply waits for its member to say “yes, that was me”. @if ($in['source'] === 'mailgun') Turn on the spam filter for your domain in Mailgun, under Domain settings, then test again. @else Test again; if this stays, ask Postmark why its emails carry no Received-SPF line. @endif</div>
        @endif
        <div class="fwa-in-row">
            <div>
                <div class="fwa-in-name"><b id="in-reply">Reply to a discussion</b></div>
                <p>Members answer a notification from their inbox.</p>
                <p class="fwa-in-n"><b>{{ number_format($replies) }}</b> {{ $replies === 1 ? 'reply' : 'replies' }} came in</p>
            </div>
            <button type="button" role="switch" aria-checked="{{ $in['reply'] ? 'true' : 'false' }}" aria-labelledby="in-reply" class="fwa-bsky-switch" wire:click="replies({{ $in['reply'] ? 'false' : 'true' }})" @disabled(! $isOwner)><span></span></button>
        </div>
        <div class="fwa-in-row">
            <div>
                <div class="fwa-in-name"><b id="in-start">Start a discussion</b><span class="fwa-in-pro">Pro</span></div>
                <p>Write to the community’s address, or a tag’s own.</p>
                @if ($pro && $in['start'] && $in['source'] === 'imap' && $in['server'] !== '' && ! str_contains($in['methods'], 'dmarc'))<p class="fwa-in-n">Your mail server doesn’t check DMARC, so each discussion waits for its member to say it was theirs.</p>@endif
                @if ($pro)<p class="fwa-in-n"><b>{{ number_format($started) }}</b> {{ $started === 1 ? 'discussion' : 'discussions' }} started</p>
                @elseif (app(\Forumwright\Support\Pro::class)->here())<p><a href="https://forumwright.com/pricing" target="_blank" rel="noopener">See plans</a></p>@else<p>Not part of Forumwright from Composer yet.</p>@endif
            </div>
            @if ($pro)<button type="button" role="switch" aria-checked="{{ $in['start'] ? 'true' : 'false' }}" aria-labelledby="in-start" class="fwa-bsky-switch" wire:click="starts({{ $in['start'] ? 'false' : 'true' }})" @disabled(! $isOwner)><span></span></button>@endif
        </div>
        @if ($editingStart)
            <form wire:submit="saveStart" class="fwa-in-form">
                <div class="fwa-field"><label for="in-saddr">The community’s address</label><input id="in-saddr" type="email" wire:model="startAddress" placeholder="post@yourforum.com" maxlength="190" autocapitalize="none" spellcheck="false" dir="ltr">
                    <small>Have it arrive in the same place as replies.</small></div>
                <div class="fwa-field"><label for="in-stag">Discussions go to</label><select id="in-stag" wire:model="startTag"><option value="">Pick a tag</option>@foreach ($tags as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select></div>
                <div class="fwa-field"><label for="in-sdom">A domain for tags (optional)</label><input id="in-sdom" type="text" wire:model="startDomain" placeholder="post.yourforum.com" maxlength="190" autocapitalize="none" spellcheck="false" dir="ltr">
                    <small>With one, a tag called Gear is <bdi dir="ltr">gear@post.yourforum.com</bdi>. Without, it’s <bdi dir="ltr">post+gear@yourforum.com</bdi>.</small></div>
                @error('start')<p class="fwa-error" role="alert">{{ $message }}</p>@enderror
                <div class="fwa-mail-row" style="margin-top:0"><button type="submit" class="fwa-mail-btn">Save</button><button type="button" class="fwa-mail-btn is-line" wire:click="cancel">Cancel</button></div>
            </form>
        @elseif ($pro && $in['start'])
            @include('forumwright::admin.copy', ['value' => $in['start_address'], 'class' => 'fwa-in-addr'])
            @if ($tags->isNotEmpty())
                <details class="fwa-in-more"><summary>A tag’s own address<svg viewBox="0 0 20 20" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 8 5 5 5-5"/></svg></summary><ul class="fwa-in-tags" style="margin-top:0">@foreach ($tags as $t)<li><b>{{ $t->name }}</b><span dir="ltr">{{ $setup->tagAddress($t->slug) }}</span></li>@endforeach</ul></details>
            @endif
            @if ($isOwner)<button type="button" class="fwa-mail-btn is-line is-small" wire:click="editStart">Change these addresses</button>@endif
        @endif
        <div class="fwa-in-part">
            <div class="fwa-in-name"><b>{{ $sources[$in['source']] }}</b>@if ($test && $test['arrived'])<span class="fwa-mail-why is-ok">Mail arrives</span>@elseif (! $test)<span class="fwa-mail-why">Not tested</span>@endif</div>
            <p class="fwa-muted" style="margin:4px 0 0;font-size:14px;overflow-wrap:anywhere"><bdi dir="ltr">{{ $in['address'] }}</bdi>@if ($look && in_array($in['source'], ['imap', 'mailwright'], true)) · looked {{ $look['at'] > time() - 60 ? 'just now' : \Illuminate\Support\Carbon::createFromTimestamp($look['at'])->diffForHumans() }}@endif</p>
            @if ($isOwner)
                <div class="fwa-mail-row" style="margin-top:12px">
                    <button type="button" class="fwa-mail-btn is-line is-small" wire:click="test" wire:loading.attr="disabled" wire:target="test">Test it</button>
                    <button type="button" class="fwa-mail-btn is-line is-small" wire:click="edit">Change</button>
                </div>
            @endif
        </div>
    @endif
</section>
