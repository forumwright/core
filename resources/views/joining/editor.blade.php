{{-- The question being written ($editing). Nobody is asked it before "Done". --}}
@php
    $picks = in_array($editing['kind'], ['one', 'many'], true);
    $wrong = fn (string $k) => $errors->has($k) ? new \Illuminate\Support\HtmlString(' aria-invalid="true" aria-describedby="fwq-'.$k.'-error"') : '';
@endphp
<form class="fwq-ed" wire:submit="done" x-data x-init="$nextTick(() => $el.querySelector('input').focus())">
    <div><label for="fwq-text">{{ $editing['kind'] === 'tick' ? 'What they agree to' : 'Your question' }}</label><input class="fwg-in" id="fwq-text" maxlength="{{ $Q::TEXT }}" autocomplete="off" dir="auto" wire:model.live.debounce.300ms="draft.text"{{ $wrong('text') }}>@include('forumwright::joining.wrong', ['k' => 'text'])</div>
    <div><label for="fwq-help">A line of help <small>optional</small></label><input class="fwg-in" id="fwq-help" maxlength="{{ $Q::TEXT }}" autocomplete="off" dir="auto" wire:model.live.debounce.300ms="draft.help"></div>
    @if ($picks)
        <fieldset><legend>To pick from</legend>
            @foreach ($editing['options'] as $i => $o)
                <span class="fwq-opt" wire:key="o-{{ $i }}"><input class="fwg-in" id="fwq-option-{{ $i }}" maxlength="{{ $Q::OPTION }}" autocomplete="off" dir="auto" aria-label="Choice {{ $i + 1 }}" wire:model.live.debounce.300ms="draft.options.{{ $i }}"{{ $i === 0 ? $wrong('options') : '' }}><button type="button" wire:click="removeOption({{ $i }})" aria-label="Remove choice {{ $i + 1 }}" @disabled(count($editing['options']) <= $Q::LEAST_OPTIONS)>{{ $icon('x-mark', 20) }}</button></span>
            @endforeach
            @include('forumwright::joining.wrong', ['k' => 'options'])
            @if (count($editing['options']) < $Q::MOST_OPTIONS)<button type="button" class="fwq-link" wire:click="addOption">{{ $icon('plus', 18) }}Another one</button>@else<p>Eight at most.</p>@endif
        </fieldset>
    @endif
    @if ($editing['kind'] === 'tick')
        <div><label for="fwq-to">A link beside it <small>optional</small></label>
            <select class="fwg-in" id="fwq-to" wire:model.live="draft.to"{{ $wrong('to') }}><option value="">No link</option>@foreach ($pages as $p)<option value="{{ $p->id }}">{{ $p->title }}</option>@endforeach<option value="else">Another address…</option></select>@include('forumwright::joining.wrong', ['k' => 'to'])</div>
        @if (($draft['to'] ?? '') === 'else')<div><label for="fwq-address">Its address</label><input class="fwg-in" id="fwq-address" maxlength="500" dir="ltr" inputmode="url" autocapitalize="none" spellcheck="false" placeholder="https://" wire:model="draft.address"{{ $wrong('address') }}>@include('forumwright::joining.wrong', ['k' => 'address'])</div>@endif
        @if (($draft['to'] ?? '') !== '')<div><label for="fwq-words">What the link says</label><input class="fwg-in" id="fwq-words" maxlength="{{ $Q::LINK }}" autocomplete="off" dir="auto" placeholder="Read them" wire:model.live.debounce.300ms="draft.words"{{ $wrong('words') }}>@include('forumwright::joining.wrong', ['k' => 'words'])</div>@endif
    @endif
    <label class="fwq-must"><input type="checkbox" wire:model.live="draft.required"><span>They have to answer it</span></label>
    <div class="fwq-b"><button type="submit" class="fwg-btn is-main">Done</button><button type="button" class="fwg-btn is-quiet" wire:click="cancel">Cancel</button>@unless ($fresh)<button type="button" class="fwq-link is-bad" wire:click="drop('{{ $editing['id'] }}')">{{ $icon('trash', 18) }}Delete</button>@endunless</div>
</form>
