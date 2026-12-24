{{-- React: the button and the counts. Works as a plain form; the picker (resources/js/react.js) downloads the first time someone reaches for it. Needs $subject (a post or reply); $compact for the small size. --}}
@php
    $rx = app(\Forumwright\Reactions\Reactions::class);
    $rxViewer = auth()->user() instanceof \Forumwright\Models\User ? auth()->user() : null;
@endphp
@if ($rx->on())
    @php
        $rxType = $subject instanceof \Forumwright\Models\Post ? 'post' : 'reply';
        $rxState = $rx->state($rxViewer, $subject);
        $rxName = \Forumwright\Reactions\Reactions::name(...);
        $rxArt = \Forumwright\Reactions\Reactions::art(...);
        $rxMine = $rxState['mine'];
    @endphp
    <form method="POST" action="{{ route('forumwright.react', ['type' => $rxType, 'id' => $subject->id]) }}" id="rx-{{ $rxType }}-{{ $subject->id }}" class="fw-rx {{ ($compact ?? false) ? 'is-small' : '' }}" data-fw-react="{{ json_encode(['n' => (object) $rxState['n'], 'b' => (object) $rxState['b']] + $rxState) }}">
        @csrf
        <button name="kind" value="{{ $rxMine ?? $rx->usual() }}" class="fw-rx-btn" aria-haspopup="menu" aria-label="{{ $rxMine ? __('forumwright::reactions.change', ['name' => $rxName($rxMine)]) : __('forumwright::reactions.react') }}">
            @if ($rxMine)<span class="fw-rx-art">@if ($src = $rxArt($rxMine))<img src="{{ $src }}" alt="">@endif</span><span>{{ $rxName($rxMine) }}</span>
            @else<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="13" r="8"/><path d="M8 15.2c1.600 2 4.400 2 6 0M8.400 10.800v.1M13.600 10.800v.1M19.500 2.500v5M17 5h5"/></svg><span>{{ __('forumwright::reactions.react') }}</span>@endif
        </button>
        @foreach ($rxState['n'] as $kind => $n)
            <button name="kind" value="{{ $kind }}" class="fw-rx-chip {{ isset($rxState['b'][$kind]) ? 'is-big' : '' }}" style="--k: {{ \Forumwright\Reactions\Reactions::KINDS[$kind] ?? '#8a9bff' }}" aria-pressed="{{ $kind === $rxMine ? 'true' : 'false' }}" aria-label="{{ __('forumwright::reactions.count', ['name' => $rxName($kind), 'count' => number_format($n)]) }}"><span class="fw-rx-art">@if ($src = $rxArt($kind))<img src="{{ $src }}" alt="">@endif</span><span>{{ number_format($n) }}</span></button>
        @endforeach
    </form>
    @once
        <script type="application/json" data-fw-react-set>@json($rx->picker($rxViewer !== null), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES)</script>
    @endonce
@endif
