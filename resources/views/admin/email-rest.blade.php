{{-- The mail server says "not now" (Mail\Owed::state()): since when, what waits, when we ask again, and what helps. --}}
@php $clock = fn ($at) => '<time datetime="'.$at->toIso8601String().'" x-data x-text="new Date($el.dateTime).toLocaleTimeString(\'en-US\', { hour: \'numeric\', minute: \'2-digit\' })'.($at->lt(now()->subHours(20)) ? ' + \' on \' + new Date($el.dateTime).toLocaleDateString(\'en-US\', { month: \'long\', day: \'numeric\' })' : '').'">'.e($at->isoFormat('LT')).' UTC</time>'; @endphp
<div class="fwa-alert" role="alert">
    <p><b>{{ $rest['answers'] ? 'Your host stopped taking emails' : 'Your mail server stopped answering' }} at {!! $clock($rest['since']) !!}.</b>
        @if ($rest['waiting'] > 0){{ $rest['waiting'] === 1 ? '1 email for a password or an account is waiting.' : number_format($rest['waiting']).' emails for passwords and accounts are waiting.' }} They go first.@else Nobody is waiting for a password or a confirmation.@endif
        Digests wait too. We {{ $rest['next']->isPast() ? 'try again within a few minutes' : 'try again at' }}@if ($rest['next']->isFuture()) {!! $clock($rest['next']) !!}@endif.</p>
    <p style="margin-top: 6px">@if ($rest['answers']) Most hosts allow only so many emails an hour or a day. Ask yours for more, or switch to a sending service. @else Ask your host whether the mail server is running, and check the server and port. @endif
        @if ($isOwner)<button type="button" wire:click="change" style="font-weight: 600; text-decoration: underline">Change how email is sent</button>@endif</p>
    @if ($rest['answers'])<p style="margin-top: 6px">The server said: {{ $rest['said'] }}</p>@endif
</div>
