{{--
    One direction and the menu that changes it. Inside an x-data from network-way-state.
    $id (letters, digits, dashes), $way (both, out, in, mixed or ''), $of (what it's about, for a screen reader), $network,
    $save (what Alpine runs; `way` is the choice), and for a network whose pairs differ $differ (how, in words) and $count.
--}}
@php
    $words = \Forumwright\Networks\Networks::WAYS;
    $there = \Forumwright\Networks\Networks::name($network);
    $says = ['both' => 'What’s posted here goes out, and what people write there comes in.',
        'out' => 'Nothing new comes in from '.$there.'. '.($network === 'telegram' ? 'Edits' : 'Edits and deletions').' there still count for what’s already here.',
        'in' => 'Nothing new goes to '.$there.', answers from here included. What’s there stays.'];
    $differ ??= null;
@endphp
<button type="button" class="fwn-way" id="fwn-b-{{ $id }}" aria-haspopup="menu" x-bind:aria-expanded="at === '{{ $id }}'" aria-controls="fwn-m-{{ $id }}" aria-label="{{ $of }}: {{ $words[$way] ?? 'Mixed' }}. Change the direction" x-on:click="show('{{ $id }}')" x-on:keydown.down.prevent="at === '{{ $id }}' || show('{{ $id }}')">
    @include('forumwright::admin.network-way-icon', ['way' => $way])<span>{{ $words[$way] ?? 'Mixed' }}</span>
    <svg class="fwn-chev" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
</button>
<div class="fwn-menu" id="fwn-m-{{ $id }}" x-cloak x-show="at === '{{ $id }}'" x-on:click.outside="at === '{{ $id }}' &amp;&amp; ! $event.target.closest('#fwn-b-{{ $id }}') &amp;&amp; hide(false)" x-on:keydown.escape.stop="hide()" x-on:keydown.tab="hide(false)">
    <div role="menu" aria-label="{{ $of }}" x-show="ask === null" x-on:keydown.down.prevent="go('{{ $id }}', 1)" x-on:keydown.up.prevent="go('{{ $id }}', -1)" x-on:keydown.home.prevent="go('{{ $id }}', 'first')" x-on:keydown.end.prevent="go('{{ $id }}', 'last')">
        @foreach ($says as $rowWay => $rowSays)
            <button type="button" role="menuitemradio" tabindex="-1" class="fwn-opt" x-on:mouseenter="$el.focus({ preventScroll: true })" aria-checked="{{ $way === $rowWay ? 'true' : 'false' }}"
                x-on:click="{{ $way === $rowWay ? 'hide()' : ($differ !== null ? "sure('{$id}', '{$rowWay}')" : "hide(); const way = '{$rowWay}'; {$save}") }}">
                @include('forumwright::admin.network-way-icon', ['way' => $rowWay])<span><b>{{ $words[$rowWay] }}</b><small>{{ $rowSays }}</small></span>
                @if ($way === $rowWay)<svg class="fwn-ck" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>@endif
            </button>
        @endforeach
    </div>
    @if ($differ !== null)
        @foreach ($words as $rowWay => $rowWord)
            <div class="fwn-ask" role="alertdialog" aria-labelledby="fwn-q-{{ $id }}-{{ $rowWay }}" data-way="{{ $rowWay }}" x-show="ask === '{{ $rowWay }}'">
                <b id="fwn-q-{{ $id }}-{{ $rowWay }}">Set all {{ $count }} to {{ $rowWord }}?</b><p>They differ now: {{ $differ }}.</p>
                <div class="fwn-row"><button type="button" class="fwn-btn is-main" x-on:click="hide(); const way = '{{ $rowWay }}'; {{ $save }}">Set all {{ $count }}</button><button type="button" class="fwn-btn" x-on:click="hide()">Cancel</button></div>
            </div>
        @endforeach
    @endif
</div>
