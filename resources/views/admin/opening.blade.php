{{-- The opening day: for whom, who gets an email, and then who arrives. --}}
@if ($opened !== null && ! $opening)
    <section class="fwg-op is-done" wire:poll.20s>
        @include('forumwright::door.art', ['kind' => 'open'])
        <div><h2>It’s open</h2><p>{{ $opened['when'] }}{{ $opened['for'] === 'members' ? ', for your members' : '' }}. {{ $opened['mail'] ? ($opened['left'] === 0 ? number_format($opened['sent']).' '.($opened['sent'] === 1 ? 'email is' : 'emails are').' out.' : ($opened['waits'] === null ? number_format($opened['sent']).' of '.number_format($opened['sent'] + $opened['left']).' emails are out.' : '')) : 'No emails were sent.' }}</p>
            @if ($opened['waits'] !== null && $opened['left'] > 0)
                <p role="status">{{ $opened['sent'] === 0 ? 'No email is out yet' : number_format($opened['sent']).' '.($opened['sent'] === 1 ? 'is' : 'are').' out' }}, {{ number_format($opened['left']) }} {{ $opened['left'] === 1 ? 'waits' : 'wait' }}: your email provider takes no more right now. {{ $opened['waits']['us'] ? 'It says no to us: look under Email.' : '' }} {{ $opened['waits']['next'] - now()->getTimestamp() <= 60 ? 'We try again in a minute.' : 'We try again in '.(int) ceil(($opened['waits']['next'] - now()->getTimestamp()) / 60).' minutes.' }}</p>
            @endif
            @if ($opened['bad'] > 0)<p>{{ number_format($opened['bad']) }} couldn’t be delivered.</p>@endif
            <div class="fwg-dlg-b"><a class="fwg-btn" href="{{ route('forumwright.home') }}">See your community</a>@if (! $opened['mail'])<button type="button" class="fwg-btn is-clear" wire:click="tellThem">Send the emails now</button>@endif</div></div>
    </section>
    <div class="fwg-two">
        <section class="fwg-card fwg-arr"><div class="fwg-ring" style="--p:{{ round($opened['came'] / max(1, $opened['all']) * 100, 1) }}"><span><b>{{ number_format($opened['came']) }}</b>of {{ number_format($opened['all']) }}</span></div>
            <div><h3>{{ match (true) { $opened['came'] === 0 => 'Nobody yet', $opened['came'] < $opened['all'] / 5 => 'The first ones are coming in', $opened['came'] < $opened['all'] * .75 => 'It’s filling up', default => 'Nearly everybody is here' } }}</h3><p>{{ number_format($opened['came']) }} of {{ number_format($opened['all']) }} {{ $opened['came'] === 1 ? 'has' : 'have' }} been here since you opened.</p></div></section>
        <section class="fwg-card"><h3>Here lately</h3>
            <ul class="fwg-came">@forelse ($opened['last'] as $u)<li wire:key="came-{{ $u->id }}">@if ($face = $u->avatarUrl())<img src="{{ $face }}" alt="" width="40" height="40">@else<i>{{ $u->initials() }}</i>@endif<b><bdi>{{ $u->display_name }}</bdi></b><small>{{ $u->last_seen_at?->diffForHumans() }}</small></li>@empty<li><p>They show up here one by one.</p></li>@endforelse</ul></section>
    </div>
@else
    <section class="fwg-op">
        @include('forumwright::door.art', ['kind' => 'open'])
        <div><h2>Open your community</h2><p>You press, and it’s open. Nothing opens by the clock.</p></div>
    </section>
    <section class="fwg-card fwg-step">
        <h3>For whom?</h3>
        <div class="fwg-whom" role="radiogroup" aria-label="For whom?">
            @foreach (['open' => ['globe-alt', 'Everybody', 'Visitors look around, and search engines may come.'], 'members' => ['lock-closed', 'Only for members', 'Your members come in. Visitors go on meeting the door, and you say yes to each new member.']] as $k => [$icon, $h, $p])
                <label class="{{ $whom === $k ? 'is-on' : '' }}"><input type="radio" name="whom" value="{{ $k }}" wire:model.live="whom">{{ \Forumwright\Admin\Hero::icon($icon, 26) }}<span><b>{{ $h }}</b><small>{{ $p }}</small></span></label>
            @endforeach
        </div>
    </section>
    <section class="fwg-card fwg-step">
        <div class="fwg-big"><h3 id="fwg-mail">Tell them by email</h3><button type="button" class="fwg-sw" role="switch" aria-checked="{{ $mail ? 'true' : 'false' }}" aria-labelledby="fwg-mail" wire:click="$toggle('mail')"><i></i></button></div>
        @if ($told['before'] !== null)<p>They were told that it’s open on {{ now()->setTimestamp($told['before'])->format('F j, Y') }}. Turn this on to write to everybody again.</p>@endif
        <ul class="fwg-who {{ $mail ? '' : 'is-off' }}">
            <li><b>{{ number_format($told['new']) }}</b><div><strong>Set your password</strong><p>Moved here and never signed in yet</p></div></li>
            <li><b>{{ number_format($told['others']) }}</b><div><strong>We’re open</strong><p>Already have a password</p></div></li>
            @if ($told['none'] > 0)<li class="is-none"><b>{{ number_format($told['none']) }}</b><div><strong>Nothing</strong><p>Their old place had no email address for them</p><details><summary>Who are they?</summary><p>{{ $told['names']->implode(', ') }}{{ $told['none'] > $told['names']->count() ? ' and '.number_format($told['none'] - $told['names']->count()).' more' : '' }}. Know one of them? Add an address on their page.</p></details></div></li>@endif
        </ul>
    </section>
    <div class="fwg-go">
        <button type="button" class="fwg-btn is-main is-xl" wire:click="openIt" wire:loading.attr="disabled">Open it now</button>
        <button type="button" class="fwg-btn is-xl" wire:click="$toggle('reading')" aria-expanded="{{ $reading ? 'true' : 'false' }}">{{ $reading ? 'Hide the emails' : 'Read both emails' }}</button>
        <button type="button" class="fwg-btn is-quiet is-xl" wire:click="$set('opening', false)">Not now</button>
        <small>{{ ! $mail ? 'Nobody is told. You can still send the emails later.' : ($told['new'] + $told['others'] === 0 ? 'There’s nobody to write to yet.' : 'The last one leaves after about '.max(1, (int) ceil(($told['new'] + $told['others']) / \Forumwright\Door\Opening::BATCH)).' '.(($told['new'] + $told['others']) <= \Forumwright\Door\Opening::BATCH ? 'minute' : 'minutes').'.') }}</small>
    </div>
    @if ($reading)
        <div class="fwg-two fwg-mails">@foreach ($letters as $title => $html)<section><h3>{{ $title }}</h3><iframe srcdoc="{{ $html }}" sandbox title="{{ $title }}"></iframe></section>@endforeach</div>
    @endif
@endif
