<x-filament-panels::page>
    @php $reaches = $fedi['followers'] > 0; @endphp
    <div class="fwa fwa-bsky">
        <x-forumwright::admin.hero :hero="$hero">
            @if ($on && ! $silent)<button type="button" class="fh-do" x-data="{ done: false }" x-on:click="navigator.clipboard?.writeText(@js($handle)).then(() => { done = true; setTimeout(() => done = false, 1800) })"><span x-show="! done">Copy handle</span><span x-show="done" x-cloak role="status">Copied</span></button>@endif
        </x-forumwright::admin.hero>
        <div class="fwa-bsky-cols is-mixed">
            <div class="fwa-stack">
                @if ($silent)
                    <section class="fwa-card fwa-bsky-pad">
                        <h3>What was saved can’t be read</h3>
                        @include('forumwright::admin.old-key', ['restored' => false])
                    </section>
                @endif
                <section class="fwa-card fwa-bsky-pad">
                    <h3>Latest shared</h3>
                    @if ($fedi['shared']->isEmpty())
                        <p class="fwa-bsky-say">{{ $on ? 'The next public discussion or group post shows up here, with how many followers elsewhere it went to. Posts from before this was added aren’t counted.' : 'Nothing goes out while the fediverse is off. Turn it on in the settings below.' }}</p>
                    @else
                        <ul class="fwa-bsky-list">
                            @foreach ($fedi['shared'] as $p)
                                <li><a href="{{ $p->url() }}" class="fwa-bsky-title">{{ $p->title ?: \Illuminate\Support\Str::limit((string) $p->search_text, 70) }}</a><span class="fwa-muted">{{ $p->created_at?->diffForHumans() }}</span><span class="fwa-bsky-why {{ $p->fed_reach > 0 ? 'is-soon' : '' }}">{{ trans_choice('{0} No followers yet|{1} To 1 follower|[2,*] To :count followers', $p->fed_reach, ['count' => number_format($p->fed_reach)]) }}</span>@if (($fedi['answers'][$p->id] ?? 0) > 0)<span class="fwa-bsky-why is-back">{{ trans_choice('{1} 1 reply back|[2,*] :count replies back', $fedi['answers'][$p->id], ['count' => number_format($fedi['answers'][$p->id])]) }}</span>@endif</li>
                            @endforeach
                        </ul>
                    @endif
                </section>
                @if ($fedi['back']->isNotEmpty())
                    <section class="fwa-card fwa-bsky-pad">
                        <h3>Latest from elsewhere</h3>
                        <ul class="fwa-bsky-list">
                            @foreach ($fedi['back'] as $r)
                                <li>@if ($r->author)<span class="fwa-bsky-face">@include('forumwright::partials.avatar', ['user' => $r->author, 'size' => 40])</span>@endif<span style="min-width:0;flex:1"><b>{{ \Illuminate\Support\Str::limit(\Forumwright\Content\RichText::plain($r->body), 110) }}</b><span class="fwa-muted">{{ $r->author?->display_name ?? 'Someone' }} · {{ $r->created_at?->diffForHumans() }}</span></span><a href="{{ $r->post->url() }}?reply={{ $r->id }}#r{{ $r->id }}" aria-label="View the reply from {{ $r->author?->display_name ?? 'someone' }}">View</a></li>
                            @endforeach
                        </ul>
                    </section>
                @endif
                <section class="fwa-card fwa-bsky-pad is-later">
                    <h3>Where followers are</h3>
                    @if ($fedi['servers']->isEmpty())
                        <p class="fwa-bsky-say">Nobody on the fediverse follows yet. Anyone on Mastodon and the rest can: they search for <b><bdi dir="ltr">{{ $handle }}</bdi></b> and press Follow.</p>
                    @else
                        <ul class="fwa-bsky-bars">
                            @foreach ($fedi['servers'] as $s)
                                <li><span><bdi dir="ltr">{{ $s->domain }}</bdi><b>{{ number_format($s->n) }}</b></span><i aria-hidden="true"><i style="width: {{ max(3, (int) round(100 * $s->n / $fedi['servers'][0]->n)) }}%"></i></i></li>
                            @endforeach
                        </ul>
                    @endif
                    @if (array_sum($fedi['bluesky']) > 0)
                        <p class="fwa-bsky-aside">Counted apart, from Bluesky through the bridge: {{ trans_choice('{1} :count follower|[0,*] :count followers', $fedi['bluesky']['followers'], ['count' => number_format($fedi['bluesky']['followers'])]) }} and {{ trans_choice('{1} :count reply|[0,*] :count replies', $fedi['bluesky']['replies'], ['count' => number_format($fedi['bluesky']['replies'])]) }}.</p>
                    @endif
                </section>
            </div>
            <div class="fwa-stack">
                @if ($on)
                    <section class="fwa-card fwa-bsky-pad" x-data="{ open: @js($mentionTag !== 0) }">
                        <div class="fwa-bsky-ask">
                            <div><h3 id="fedi-starts">People there can start discussions</h3><p class="fwa-bsky-say">A public post that mentions <b><bdi dir="ltr">{{ $handle }}</bdi></b> becomes a discussion here{{ $bridged ? ', from Bluesky too' : '' }}. At most three a day from one person.</p></div>
                            <button type="button" role="switch" x-bind:aria-checked="open ? 'true' : 'false'" aria-checked="{{ $mentionTag !== 0 ? 'true' : 'false' }}" aria-labelledby="fedi-starts" class="fwa-bsky-switch" x-on:click="open = ! open; if (! open && $refs.tag.value !== '0') { $refs.tag.value = '0'; $wire.mentions(0) }"><span></span></button>
                        </div>
                        <div x-show="open" @if ($mentionTag === 0) x-cloak @endif>
                            <div class="fwa-field" style="margin-top:14px"><label for="fedi-tag">Discussions go to</label><select id="fedi-tag" x-ref="tag" x-on:change="$wire.mentions(Number($event.target.value))"><option value="0">Pick a tag</option>@foreach ($tags as $tagId => $tagName)<option value="{{ $tagId }}" @selected($tagId === $mentionTag)>{{ $tagName }}</option>@endforeach</select></div>
                            <p class="fwa-bsky-aside">Only tags that guests can read and where new members can start discussions are listed. Nothing comes in until you pick one.</p>
                            <div class="fwa-bsky-ask" style="margin-top:16px">
                                <div><h3 id="fedi-hold">Check someone’s first message</h3><p class="fwa-bsky-say">It waits for a moderator. After one yes, theirs show up at once.</p></div>
                                <button type="button" role="switch" aria-checked="{{ $holds ? 'true' : 'false' }}" aria-labelledby="fedi-hold" class="fwa-bsky-switch" wire:click="holdFirst({{ $holds ? 'false' : 'true' }})"><span></span></button>
                            </div>
                        </div>
                    </section>
                @endif
                @if ($reaches)
                    <section class="fwa-card fwa-bsky-pad is-last">
                        <h3>What they follow</h3>
                        <dl class="fwa-bsky-what">
                            @foreach (['site' => 'Community', 'group' => 'Groups', 'user' => 'Members'] as $type => $label)
                                <div><dt>{{ $label }}</dt><dd>{{ number_format($fedi['follow'][$type] ?? 0) }}</dd></div>
                            @endforeach
                        </dl>
                        <p class="fwa-bsky-aside">Members who turned off sharing outside the community can’t be followed.</p>
                    </section>
                @endif
            </div>
        </div>
    </div>
    @if ($bridged)
        @php
            $working = $counts['seen'] > 0 || $there->posts->isNotEmpty();
            $why = ['author' => 'Author not on Bluesky', 'waiting' => 'Not taken by the bridge yet', 'soon' => 'On its way', 'unknown' => 'Not shown, reason unknown'];
        @endphp
        <div class="fwa fwa-bsky">
            <x-forumwright::admin.hero :hero="$bskyHero">
                @if ($there?->on || $counts['seen'] > 0)<a class="fh-do" href="https://bsky.app/profile/{{ $bskyHandle }}" target="_blank" rel="noopener noreferrer">Open on Bluesky</a>@endif
            </x-forumwright::admin.hero>
            <div class="fwa-bsky-cols is-mixed">
                <div class="fwa-stack">
                    @if ($there->posts->isNotEmpty())
                        <section class="fwa-card fwa-bsky-pad">
                            <h3>Latest there <span class="fwa-muted">{{ trans_choice('{1} 1 follower|[0,*] :count followers', $there->followers, ['count' => number_format($there->followers)]) }}@if ($there->checked) · checked {{ $there->checked->diffForHumans() }}@endif</span></h3>
                            <ul class="fwa-bsky-list">
                                @foreach ($there->posts as $p)
                                    <li><img src="{{ $pictures[$p['post']] ?? app(\Forumwright\Settings\ShareImage::class)->url() }}" alt="" width="76" height="52" loading="lazy"><span style="min-width:0;flex:1"><b>{{ $p['text'] ?: 'A picture' }}</b><span class="fwa-muted">@if ($p['at']){{ \Illuminate\Support\Carbon::parse($p['at'])->diffForHumans() }} · @endif{{ $p['repost'] ? 'passed on · ' : '' }}{{ trans_choice('{1} 1 like|[0,*] :count likes', $p['likes'], ['count' => number_format($p['likes'])]) }} · {{ trans_choice('{1} 1 repost|[0,*] :count reposts', $p['reposts'], ['count' => number_format($p['reposts'])]) }} · {{ trans_choice('{1} 1 reply|[0,*] :count replies', $p['replies'], ['count' => number_format($p['replies'])]) }}</span></span><a href="{{ $p['url'] }}" target="_blank" rel="noopener noreferrer" aria-label="View on Bluesky: {{ $p['text'] }}">View <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 4h6v6M20 4l-9 9M18 14v5a1.5 1.5 0 0 1-1.5 1.5h-11A1.5 1.5 0 0 1 4 19V7.5A1.5 1.5 0 0 1 5.5 6H10"/></svg></a></li>
                                @endforeach
                            </ul>
                        </section>
                    @endif
                    @if ($missing->isNotEmpty())
                        <section class="fwa-card fwa-bsky-pad">
                            <h3>{{ $working ? 'Not on Bluesky' : 'Why nothing shows' }}</h3>
                            @if ($missing->contains('why', 'author'))<p class="fwa-bsky-say">The likely reason: the community passes on what members post, and the bridge only shows a post if its <b>author is on Bluesky too</b>.</p>@endif
                            <ul class="fwa-bsky-list">
                                @foreach ($missing as $m)
                                    <li><a href="{{ $m['url'] }}" class="fwa-bsky-title">{{ $m['title'] }}</a><span class="fwa-muted">{{ $m['sent']->diffForHumans() }}</span><span class="fwa-bsky-why {{ $m['why'] === 'soon' ? 'is-soon' : '' }}">{{ $why[$m['why']] }}</span></li>
                                @endforeach
                            </ul>
                        </section>
                    @elseif ($there->posts->isEmpty())
                        <section class="fwa-card fwa-bsky-pad">
                            @if ($counts['seen'] > 0)
                                <h3>No posts there right now</h3>
                                <p class="fwa-bsky-say">What was there earlier has been removed on Bluesky, or Bluesky didn’t show it to us. The next public discussion shows up here again.</p>
                            @else
                                <h3>Nothing on Bluesky yet</h3>
                                <p class="fwa-bsky-say">The next public discussion shows up here, with how far it got: sent, taken by the bridge, on Bluesky. Posts from before this was added aren’t counted.</p>
                            @endif
                        </section>
                    @endif
                    @if (! $there->on && $there->note)<section class="fwa-card fwa-bsky-pad"><h3>The bridge says</h3><p class="fwa-bsky-say">{{ $there->note }}</p></section>@endif
                    <section class="fwa-card fwa-bsky-pad is-later">
                        <h3>Members on Bluesky</h3>
                        <p class="fwa-bsky-n"><b>{{ number_format($membersThere) }}</b> <span class="fwa-muted">of {{ trans_choice('{1} 1 member|[0,*] :count members', $members, ['count' => number_format($members)]) }}@if ($membersAsked > $membersThere) · {{ number_format($membersAsked - $membersThere) }} waiting for the bridge @endif</span></p>
                        <p class="fwa-bsky-say">Members turn it on in their profile settings. The bridge wants a profile picture and an account that’s a week old; we ask again a few times for members it turns down, then leave it to them.</p>
                    </section>
                </div>
                <div class="fwa-stack">
                    <section class="fwa-card fwa-bsky-pad {{ $posting ? '' : 'is-offer' }}">
                        <div style="display:flex;gap:14px;align-items:flex-start">
                            <div style="flex:1;min-width:0"><h3 id="bsky-own">Post as the community</h3><p class="fwa-bsky-say">Each new public discussion goes to Bluesky from the community’s own account: its title, link and picture. Works even when the author isn’t on Bluesky.</p></div>
                            <button type="button" role="switch" aria-checked="{{ $posting ? 'true' : 'false' }}" aria-labelledby="bsky-own" class="fwa-bsky-switch" wire:click="postAsCommunity({{ $posting ? 'false' : 'true' }})"><span></span></button>
                        </div>
                        @if ($posting)
                            <div class="fwa-bsky-ask" style="margin-top:16px">
                                <div><h3 id="bsky-answers">Members may answer through it</h3><p class="fwa-bsky-say">Members who aren’t on Bluesky are asked once whether their answers may go there too, from the community’s account with their name in front. Someone new is asked after their first post here is approved.</p></div>
                                <button type="button" role="switch" aria-checked="{{ $answering ? 'true' : 'false' }}" aria-labelledby="bsky-answers" class="fwa-bsky-switch" wire:click="answerAsCommunity({{ $answering ? 'false' : 'true' }})"><span></span></button>
                            </div>
                            <p class="fwa-bsky-aside">Turning this off stops new answers. What’s on Bluesky stays there until its author or a moderator removes it here. Whoever turned off sharing outside the community is always left out.</p>
                        @endif
                    </section>
                    <section class="fwa-card fwa-bsky-pad">
                        <h3>Stop bridging</h3>
                        <p class="fwa-bsky-say">The community’s account on Bluesky goes away, with what it posted there.</p>
                        <button type="button" class="fwa-mail-btn is-line is-small" style="margin-top:12px" wire:click="bridge(false)" wire:confirm="Stop bridging the community to Bluesky? Its account there goes away.">Stop bridging</button>
                    </section>
                </div>
            </div>
        </div>
    @endif
    <div class="{{ $bridged ? 'fwa' : 'fwa-cols' }}">
        <form wire:submit="save" class="fwa-stack">
            {{ $this->form }}
            <div><x-filament::button type="submit">Save</x-filament::button></div>
        </form>
        @unless ($bridged)
            <div class="fwa-stack" style="gap:16px">
                <x-filament::section>
                    <x-slot name="heading">Bluesky</x-slot>
                    <p class="fwa-note">Bridge the community to Bluesky through Bridgy Fed, the open-source bridge: Bluesky people can follow it, and their replies come back here.</p>
                    <div style="margin-top:12px"><x-filament::button wire:click="bridge(true)">Bridge to Bluesky</x-filament::button></div>
                </x-filament::section>
            </div>
        @endunless
    </div>
</x-filament-panels::page>
