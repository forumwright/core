{{-- One of the owner's questions, as somebody who joins sees it: $q from Joining\Questions. Real fields, so the keyboard and screen readers know them. $still: only to look at, in the admin. --}}
@php
    $key = 'answers.'.$q['id'];
    $id = 'ask-'.$q['id'].(empty($still) ? '' : '-still');
    $wrong = $errors->has($key);
    $said = implode(' ', array_filter([$q['help'] !== '' ? $id.'-help' : null, $wrong ? $id.'-error' : null]));
    $aria = new \Illuminate\Support\HtmlString(($wrong ? ' aria-invalid="true" data-fw-wrong' : '').($said !== '' ? ' aria-describedby="'.$said.'"' : '').($q['required'] ? ' required' : ''));
    $model = new \Illuminate\Support\HtmlString(empty($still) ? 'wire:model="'.$key.'"' : 'tabindex="-1"');
@endphp
<div class="fw-ask" wire:key="{{ $id }}">
    @if ($q['kind'] === 'tick')
        <div class="fw-ask-tick">
            <label for="{{ $id }}"><input id="{{ $id }}" type="checkbox" value="1" {{ $model }}{{ $aria }}><i aria-hidden="true"><x-fw::icon name="check" :size="17" /></i><span dir="auto">{{ $q['text'] }}</span>@unless ($q['required']) <small class="fw-ask-opt">{{ __('forumwright::joining.optional') }}</small>@endunless</label>
            @if ($q['link'])<a class="fw-way-link" href="{{ $q['link']['to'] }}" target="_blank" rel="noopener" dir="auto">{{ $q['link']['words'] }}<span class="sr-only"> {{ __('forumwright::joining.new_tab') }}</span></a>@endif
        </div>
        @if ($q['help'] !== '')<p class="fw-help" id="{{ $id }}-help"><span dir="auto">{{ $q['help'] }}</span></p>@endif
    @elseif ($q['options'] !== [])
        <fieldset id="{{ $id }}" @if ($q['kind'] === 'one') role="radiogroup" @if ($q['required']) aria-required="true" @endif @endif @if ($said !== '') aria-describedby="{{ $said }}" @endif>
            <legend class="fw-label"><span dir="auto">{{ $q['text'] }}</span>@unless ($q['required']) <small class="fw-ask-opt">{{ __('forumwright::joining.optional') }}</small>@endunless</legend>
            @if ($q['help'] !== '')<p class="fw-help" id="{{ $id }}-help"><span dir="auto">{{ $q['help'] }}</span></p>@endif
            <div class="fw-ask-picks">
                @foreach ($q['options'] as $i => $option)
                    <label class="fw-ask-pick"><input type="{{ $q['kind'] === 'one' ? 'radio' : 'checkbox' }}" name="{{ $id }}" value="{{ $option }}" {{ $model }} @if ($wrong) aria-invalid="true" @if ($i === 0) data-fw-wrong @endif @endif><i aria-hidden="true">@if ($q['kind'] === 'many')<x-fw::icon name="check" :size="14" />@endif</i><span dir="auto">{{ $option }}</span></label>
                @endforeach
            </div>
            @if ($q['kind'] === 'one' && ! $q['required'] && empty($still))<button type="button" class="fw-way-link" x-data x-cloak x-show="$wire.answers['{{ $q['id'] }}']" x-on:click="$wire.answers['{{ $q['id'] }}'] = ''; $root.closest('fieldset').querySelector('input').focus()">{{ __('forumwright::joining.none') }}</button>@endif
        </fieldset>
    @else
        <label for="{{ $id }}" class="fw-label"><span dir="auto">{{ $q['text'] }}</span>@unless ($q['required']) <small class="fw-ask-opt">{{ __('forumwright::joining.optional') }}</small>@endunless</label>
        @if ($q['help'] !== '')<p class="fw-help" id="{{ $id }}-help"><span dir="auto">{{ $q['help'] }}</span></p>@endif
        @if ($q['kind'] === 'long')<textarea id="{{ $id }}" rows="3" maxlength="{{ \Forumwright\Joining\Questions::KINDS['long'] }}" class="fw-input" dir="auto" {{ $model }}{{ $aria }}></textarea>
        @else<input id="{{ $id }}" type="text" maxlength="{{ \Forumwright\Joining\Questions::KINDS['short'] }}" class="fw-input" dir="auto" autocomplete="off" {{ $model }}{{ $aria }}>@endif
    @endif
    @if ($wrong)<p id="{{ $id }}-error" class="fw-error" role="alert"><x-fw::icon name="warning" :size="17" /><span>{{ $errors->first($key) }}</span></p>@endif
</div>
