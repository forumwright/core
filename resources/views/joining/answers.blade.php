{{-- What somebody answered when they joined: a stranger's words, so plain text and nothing that can be followed. $answers from Joining\Answers --}}
@if (empty($plain))
    @assets
        @include('forumwright::joining.answers-styles')
    @endassets
@else {{-- the door is a page of its own, without Livewire --}}
    @include('forumwright::joining.answers-styles')
    <style>.fw-door-mine{width:100%;max-width:520px}.fw-door-mine summary{min-height:44px;display:flex;align-items:center;font-weight:600;color:var(--fw-accent);cursor:pointer}.fw-door-mine[open] summary{margin-block-end:6px}</style>
@endif
<dl class="fw-qa">
    @foreach ($answers as $a)
        <div>
            <dt><bdi>{{ $a['q'] }}</bdi></dt>
            @if ($a['a'] === true)<dd class="is-yes"><svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.500 4.500L19 7.500"/></svg>{{ __('forumwright::joining.ticked') }}</dd>
            @elseif (is_array($a['a']) || ($a['kind'] === 'one' && $a['a']))<dd><ul>@foreach ((array) $a['a'] as $one)<li dir="auto">{{ $one }}</li>@endforeach</ul></dd>
            @elseif (is_string($a['a']) && $a['a'] !== '')<dd @if ($a['kind'] === 'long') class="is-long" @endif><bdi>{{ $a['a'] }}</bdi></dd>
            @else<dd class="is-none">{{ __($a['kind'] === 'tick' ? 'forumwright::joining.not_ticked' : 'forumwright::joining.skipped') }}</dd>@endif
        </div>
    @endforeach
</dl>
