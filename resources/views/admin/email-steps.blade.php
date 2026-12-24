{{-- How a test went, one step at a time. --}}
<ol class="fwa-mail-steps" role="status">
    @foreach ($steps as $s)
        <li class="{{ $s['ok'] ? 'is-ok' : 'is-bad' }}">
            <span aria-hidden="true">@if ($s['ok'])<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.500 4.500 4.500L19 7.500"/></svg>@else<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"><path d="m6 6 12 12M18 6 6 18"/></svg>@endif</span>
            <div><b>{{ $s['title'] }}</b><p>{{ $s['text'] }}</p></div>
        </li>
    @endforeach
</ol>
