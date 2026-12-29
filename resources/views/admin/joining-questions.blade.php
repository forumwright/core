@php
    $icon = \Forumwright\Admin\Hero::icon(...);
    $kinds = \Forumwright\Admin\Pages\JoiningQuestions::KINDS;
    $Q = \Forumwright\Joining\Questions::class;
    $n = count($all);
@endphp
<x-filament-panels::page>
    @include('forumwright::admin.who-gets-in-styles')
    @include('forumwright::joining.ask-styles')
    @include('forumwright::joining.owner-styles')
    <div class="fwg fwq">
        @include('forumwright::joining.tabs', ['at' => 'questions'])
        <x-forumwright::admin.hero :hero="$hero">
            <a class="fh-do" href="{{ route('forumwright.moderation') }}">Read what came in</a>
        </x-forumwright::admin.hero>

        <div class="fwg-two">
            <div class="fwq-col">
                <section class="fwg-card">
                    <div class="fwg-big">
                        <div><b id="fwq-sw">Ask when somebody joins</b><p>Off keeps your questions, and asks nobody.</p></div>
                        <button type="button" class="fwg-sw" role="switch" aria-checked="{{ $on ? 'true' : 'false' }}" aria-labelledby="fwq-sw" wire:click="toggle"><i></i></button>
                    </div>
                    <ol class="fwq-list">
                        @foreach ($all as $i => $q)
                            @php $open = $editing !== null && $editing['id'] === $q['id']; $shut = $q['link'] ? $behind->get($q['link']['to']) : null; @endphp
                            <li class="{{ $open ? 'is-open' : '' }}" wire:key="q-{{ $q['id'] }}">
                                <div class="fwq-row">
                                    <span class="fwq-ico">{{ $icon($kinds[$q['kind']][0], 22) }}</span>
                                    <button type="button" class="fwq-name" id="open-{{ $q['id'] }}" wire:click="edit('{{ $q['id'] }}')" aria-expanded="{{ $open ? 'true' : 'false' }}"><b><bdi>{{ $q['text'] }}</bdi></b><small>{{ $kinds[$q['kind']][1] }}{{ $q['options'] !== [] ? ', '.count($q['options']).' to pick from' : '' }}</small></button>
                                    <button type="button" class="fwq-req" aria-pressed="{{ $q['required'] ? 'true' : 'false' }}" aria-label="Required: {{ $q['text'] }}" wire:click="require('{{ $q['id'] }}')">{{ $q['required'] ? 'Required' : 'Optional' }}</button>
                                    <span class="fwq-mv">
                                        <button type="button" id="up-{{ $q['id'] }}" wire:click="move('{{ $q['id'] }}', -1)" aria-label="Move up: {{ $q['text'] }}" @disabled($i === 0)>{{ $icon('arrow-up', 19) }}</button>
                                        <button type="button" id="down-{{ $q['id'] }}" wire:click="move('{{ $q['id'] }}', 1)" aria-label="Move down: {{ $q['text'] }}" @disabled($i === $n - 1)>{{ $icon('arrow-down', 19) }}</button>
                                    </span>
                                </div>
                                @if ($shut)<div class="fwq-shut"><p>Your community is closed, and strangers can’t open “{{ $shut->title }}”.</p><button type="button" class="fwg-btn" wire:click="openPage({{ $shut->id }})">Let them read it</button></div>@endif
                                @if ($open)@include('forumwright::joining.editor')@endif
                            </li>
                        @endforeach
                        @if ($fresh)
                            <li class="is-open" wire:key="q-new">
                                <div class="fwq-row"><span class="fwq-ico">{{ $icon($kinds[$editing['kind']][0], 22) }}</span><span class="fwq-name"><b>A new question</b><small>{{ $kinds[$editing['kind']][1] }}</small></span></div>
                                @include('forumwright::joining.editor')
                            </li>
                        @endif
                    </ol>
                    @if ($gone)<p class="fwq-gone" role="status"><span>“<bdi>{{ $gone['q']['text'] }}</bdi>” is gone.</span> <button type="button" class="fwq-link" id="fwq-undo" wire:click="undo">Undo</button></p>@endif
                    @if ($n >= $Q::MOST)
                        <p class="fwq-full">{{ $icon('flag', 20) }}<span><b>Five is the most.</b> Each question more is one more reason to close the page, also for people you’d like to have. What isn’t needed for your yes can wait for their profile.</span></p>
                    @elseif ($adding || ($n === 0 && ! $fresh))
                        <div class="fwq-kinds" role="group" aria-label="What kind of question">
                            @foreach ($kinds as $k => [$i, $name, $what])<button type="button" wire:click="start('{{ $k }}')"><span class="fwq-ico">{{ $icon($i, 22) }}</span><b>{{ $name }}</b><small>{{ $what }}</small></button>@endforeach
                        </div>
                    @elseif (! $fresh)
                        <button type="button" class="fwg-btn fwq-add" id="fwq-add" wire:click="add">{{ $icon('plus', 20) }}Add a question</button>
                    @endif
                    <p class="sr-only" role="status">{{ $said }}</p>
                </section>

                <section class="fwg-card">
                    <h3>Who is asked</h3>
                    <ul class="fwq-who">
                        @foreach ([[true, 'Everybody who makes an account', 'Also when you don’t say yes to each one. Then the answers are on the member’s page.'], [false, 'Not the people you brought over', 'They were with you before.'], [false, 'Not somebody who buys', 'Paying is the yes. Nothing stands between them and what they bought.'], [false, 'Not somebody with an invitation to a group', 'One of your members wants them there. You still say yes to them.']] as [$yes, $h, $p])
                            <li class="{{ $yes ? 'is-yes' : '' }}"><i>{{ $icon($yes ? 'check' : 'x-mark', 18) }}</i><div><b>{{ $h }}</b><p>{{ $p }}</p></div></li>
                        @endforeach
                    </ul>
                </section>
                <p class="fwq-care">{{ $icon('eye', 20) }}<span>Ask only what you need to decide. Health, religion or politics are answers you’d have to guard, so better don’t ask. Answers delete themselves a year after your yes, and {{ \Forumwright\Joining\Answers::DAYS_TURNED_AWAY }} days after a no.</span></p>
            </div>

            <section class="fwg-see fwq-see">
                <h3>The form, as they see it</h3>
                <div class="fwq-pv" inert>
                    @if ($seen === [])
                        <div class="fwq-none">{{ $icon('check', 26) }}<b>Nothing extra</b><p>The form is the same as before you had questions.</p></div>
                    @else
                        @if (count($seen) > 1)@include('forumwright::joining.steps', ['at' => 2, 'n' => count($seen)])@endif
                        <b class="fwq-h">{{ count($seen) > 1 ? trans_choice('forumwright::joining.title', count($seen)) : 'Below the password' }}</b>
                        @foreach ($seen as $q)@include('forumwright::joining.question', ['q' => $q, 'still' => true])@endforeach
                        <p class="fw-ask-who">{{ $icon('lock-closed', 18) }}<span>{{ trans_choice('forumwright::joining.only_team', count($seen)) }}</span></p>
                        <span class="fwg-btn is-main fwq-make">{{ __('forumwright::auth.create_account') }}</span>
                    @endif
                </div>
            </section>
        </div>
    </div>
    @script
    <script>
        // After a button the cursor stays with the question: the first of these that's there and can be used.
        $wire.on('fw-ask-focus', ({ where }) => setTimeout(() => {
            for (const one of where) {
                const e = one.startsWith('.') ? document.querySelector(one) : document.getElementById(one);
                if (e && ! e.disabled) { e.focus(); e.scrollIntoView({ block: 'nearest' }); return; } // Safari on a phone doesn't scroll there by itself
            }
        }, 60));
    </script>
    @endscript
</x-filament-panels::page>
