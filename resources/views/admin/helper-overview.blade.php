@php
    $most = max(1, max($days));
    $today = count($days);
    $parts = array_filter([['answered', $m['answered'], '#2b59c3'], ['to a person', $m['person'], '#e0a106'], ['waiting for you', $m['waiting'], '#7a4bc2'], ['left alone', $m['alone'], '#8a94a6']], fn (array $p): bool => $p[1] > 0);
    $trying = ($trial['is'] ?? null) === 'trying';
    $form = $replacing || ! $hasKey || ($is === 'key' && in_array($state['why'], ['key', 'unreadable'], true));
    $typed = $companies[$company]['name'] ?? $companyName;
@endphp
<div class="fwh-two">
    <div>
        @if ($failures !== [] && $is !== 'ok')
            <section class="fwh-card"><h2>What happened</h2>
                <div>@foreach ($failures as $f)<div class="fwh-row"><span class="fwh-no">{{ $icon('no', 19) }}</span><b class="fwh-g">{{ \Forumwright\Admin\Pages\HelperAdmin::trouble($f['why']) }}</b><time class="fwh-s" datetime="{{ date('c', $f['at']) }}">{{ now()->setTimestamp($f['at'])->diffForHumans() }}</time></div>@endforeach</div>
                <p class="fwh-s fwh-foot">{{ in_array('lost', array_column($failures, 'why'), true) ? 'What didn’t come in time may have cost something, so it counts.' : 'Refused tries cost nothing.' }}</p>
            </section>
        @endif
        @if ($m['all'] > 0)
            <section class="fwh-card"><h2>{{ number_format($m['all']) }} new {{ $m['all'] === 1 ? 'post' : 'posts' }}</h2>
                <div class="fwh-split" aria-hidden="true">@foreach ($parts as [$partName, $partN, $partColor])<span style="flex:{{ $partN }} 1 6px;background:{{ $partColor }}"></span>@endforeach</div>
                <ul class="fwh-legend">@foreach ($parts as [$partName, $partN, $partColor])<li><i style="background:{{ $partColor }}"></i><b>{{ number_format($partN) }}</b> <span>{{ $partName }}</span></li>@endforeach</ul>
                <p class="fwh-s" style="margin-top:12px">Left alone: thanks, chat, or staff were already there.</p>
            </section>
        @endif
        @if ($hasKey || array_sum($days) > 0)
            <section class="fwh-card"><h2 class="is-split">Cost per day <b>{{ '$'.number_format($days[$today] / 1_000_000, 2) }} today</b></h2>
                <div class="fwh-chart" role="img" aria-label="Cost per day in {{ now()->format('F') }}, up to {{ $dollars(max($days)) }}. Today {{ $dollars($days[$today]) }}">
                    @foreach ($days as $dayN => $dayCost)<span title="{{ now()->format('M') }} {{ $dayN }}: {{ '$'.number_format($dayCost / 1_000_000, 2) }}" class="{{ $dayN === $today ? 'is-today' : '' }}" style="height:{{ $dayCost === 0 ? 0 : max(2, round($dayCost / $most * 100, 1)) }}%"></span>@endforeach
                </div>
                <p class="fwh-s fwh-axis"><span>{{ now()->format('M') }} 1</span>@if ($is === 'limit' && $state['since'])<b>Limit reached on {{ \Forumwright\Members\Zones::atSite((int) $state['since'])->format('M j') }}</b>@elseif ($today > 8)<span>{{ now()->format('M') }} {{ intdiv($today, 2) }}</span>@endif @if ($today > 1)<span>{{ now()->format('M j') }}</span>@endif</p>
            </section>
        @endif
        @unless ($isOwner)
            <section class="fwh-card"><h2>How far it may go</h2>
                <dl class="fwh-facts">
                    @foreach (['month' => 'Most per month', 'member_day' => 'Per member a day', 'hour' => 'Per hour', 'thread' => 'Per discussion'] as $f => $fieldName)
                        <div><dt>{{ $fieldName }}</dt><dd>{{ $f === 'month' ? ($limit > 0 ? $dollars($limit) : 'Not set') : $limits[$f] }}</dd></div>
                    @endforeach
                </dl>
            </section>
        @else
        <form class="fwh-card" wire:submit="saveLimits"><h2>{{ $is === 'limit' ? 'Raise the limit' : 'How far it may go' }}</h2>
            <div class="fwh-fields">
                @foreach (['month' => 'Most per month', 'member_day' => 'Per member a day', 'hour' => 'Per hour', 'thread' => 'Per discussion'] as $f => $fieldName)
                    <div class="fwh-field"><label for="l-{{ $f }}">{{ $fieldName }}</label>
                        @if ($f === 'month')<span class="fwh-dollar"><input id="l-month" type="text" inputmode="decimal" wire:model="limits.month" placeholder="20.00" maxlength="12" dir="ltr" @error('limits.month') aria-invalid="true" @enderror></span>@else<input id="l-{{ $f }}" type="text" inputmode="numeric" wire:model="limits.{{ $f }}" maxlength="5" dir="ltr" @error('limits.'.$f) aria-invalid="true" @enderror>@endif
                        @error('limits.'.$f)<p class="fwh-err" role="alert">{{ $message }}</p>@enderror</div>
                @endforeach
            </div>
            @if ($is === 'limit')
                <p class="fwh-s" style="margin-top:12px">$10 more is about {{ number_format((int) floor(10_000_000 / max(1, $each))) }} answers. It then also answers posts from the last 24 hours that nobody has answered.</p>
            @else
                <div class="fwh-note">{{ $icon('shield', 20) }}<p>Before each answer we set aside the most it could cost. If that doesn’t fit, it isn’t sent.@if ($limit > 0) You hear from us at {{ $dollars((int) ($limit * .8)) }}.@endif</p></div>
            @endif
            <button type="submit" class="fwh-b is-main" style="margin-top:16px">Save</button>
        </form>
        @endunless
    </div>
    <div>
        @unless ($isOwner)
            <section class="fwh-card" id="fwh-key"><h2>Key and model</h2>
                <dl class="fwh-facts">
                    <div><dt>Company</dt><dd>{{ $companyName }}</dd></div>
                    <div><dt>Key</dt><dd>{{ ! $hasKey ? 'None yet' : ($is === 'key' ? \Forumwright\Admin\Pages\HelperAdmin::trouble($state['why']) : 'Saved') }}</dd></div>
                    <div><dt>Model</dt><dd>{{ $companies[$companyKeyNow]['models'][$model][0] ?? $model }}</dd></div>
                    <div><dt>Cost</dt><dd>About {{ $cents($each) }} an answer</dd></div>
                </dl>
                <p class="fwh-note">{{ $icon('lock', 20) }}<span>Only the owner can change the key, the model and the limits.</span></p>
            </section>
        @else
        <section class="fwh-card" id="fwh-key" @if ($trying) wire:poll.3s="waited" @endif><h2>Your key</h2>
            <div class="fwh-field" style="margin-top:12px"><label for="fwh-co">Company</label>
                <select id="fwh-co" wire:model.live="company" @disabled($trying)>@foreach ($companies as $companyKey => $companyRow)<option value="{{ $companyKey }}">{{ $companyRow['name'] }}</option>@endforeach</select></div>
            @if ($company === 'google')<p class="fwh-s" style="margin-top:8px">With Google’s free plan, Google may use what you send to improve its products. Use a paid one.</p>@endif
            @if ($hasKey && ! ($replacing && $typed !== $companyName))
                <div class="fwh-row is-plain">{!! $tile('key', $is === 'key' ? '#b42318' : '#14713d') !!}<div class="fwh-g"><b>{{ $is === 'key' ? \Forumwright\Admin\Pages\HelperAdmin::trouble($state['why']) : 'Key saved' }}</b><p class="fwh-s">@if ($keyAt)Saved on {{ \Forumwright\Members\Zones::atSite($keyAt)->format('M j') }}, and locked away. @endif Nobody can read it here, not even you.</p></div></div>
            @endif
            @if ($trying)
                <p class="fwh-note" role="status" style="align-items:center"><span class="fwh-spin"></span><span>{{ now()->getTimestamp() - $trial['at'] > 180 ? 'Nothing has happened for three minutes. Is your site’s cron job or queue running?' : 'Trying it now. This can take a minute.' }}</span></p>
            @elseif (($trial['is'] ?? null) === 'works')
                <p class="fwh-note is-ok" role="status">{{ $icon('check', 20) }}<span>{{ $trial['new'] ? 'It works, and it’s saved.' : 'It works.' }}</span></p>
            @elseif (($trial['is'] ?? null) === 'failed')
                <p class="fwh-note is-bad" role="alert">{{ $icon('no', 20) }}<span><b>{{ \Forumwright\Admin\Pages\HelperAdmin::trouble($trial['why']) }}.</b> {{ match ($trial['why']) { 'key' => 'Check that you copied all of it.', 'credit' => 'Add credit or raise the limit on their site.', 'limit' => 'Raise it first.', 'busy', 'down', 'lost' => 'Try again in a few minutes.', default => '' } }}{{ $trial['new'] ? ' Nothing was saved.' : '' }}</span></p>
            @endif
            @if ($form && ! $trying)
                <form wire:submit="tryKey(true)">
                    <div class="fwh-field" style="margin-top:14px"><label for="fwh-k">New key from {{ $typed }}</label>
                        <input id="fwh-k" type="password" wire:model="key" autocomplete="off" spellcheck="false" placeholder="Paste it here" maxlength="500" dir="ltr" data-1p-ignore data-lpignore="true" @error('key') aria-invalid="true" @enderror>
                        @error('key')<p class="fwh-err" role="alert">{{ $message }}</p>@enderror</div>
                    <p class="fwh-s" style="margin-top:8px">We try it first, for less than a cent, and save it only if it works.</p>
                    <div class="fwh-do"><button type="submit" class="fwh-b is-main">Test and save</button>@if ($replacing)<button type="button" class="fwh-b" wire:click="replace(false)">Cancel</button>@endif</div>
                </form>
            @endif
            @if ($hasKey && ! $replacing && ! $trying)
                <div class="fwh-do"><button type="button" class="fwh-b" wire:click="tryKey(false)">Test it</button>@unless ($form)<button type="button" class="fwh-b" wire:click="replace(true)">Replace</button>@endunless<button type="button" class="fwh-b" wire:click="removeKey" wire:confirm="Remove the key? {{ $helper }} is quiet until there’s a new one.">Remove</button></div>
            @endif
        </section>
        <section class="fwh-card"><h2 id="fwh-models">Model</h2>
            <div class="fwh-pick" role="radiogroup" aria-labelledby="fwh-models">
                @foreach ($models as $row)
                    <label wire:key="model-{{ $row['id'] }}"><input type="radio" name="model" value="{{ $row['id'] }}" @checked($row['id'] === $model) wire:change="pickModel('{{ $row['id'] }}')"><span class="fwh-g"><b>{{ $row['name'] }}</b><span class="fwh-s">{{ $row['says'] }}</span></span><span class="fwh-price"><b>{{ $cents($row['each']) }}</b><span class="fwh-s">an answer</span></span></label>
                @endforeach
            </div>
            <p class="fwh-s" style="margin-top:12px">Estimates, a little on the high side. In our own test in December 2026, with Claude Sonnet and guides in English, an answer cost about 2 cents. Reading a new post costs about {{ $company === 'google' ? 'a tenth' : 'a hundredth' }} of a cent.</p>
        </section>
        @endunless
    </div>
</div>
