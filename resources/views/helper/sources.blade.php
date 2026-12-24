{{-- Where an answer comes from: $sources, $for (the id its numbers link to). --}}
@if ($sources !== [])
<div class="fwh-src">
    @foreach ($sources as $rowSource)<a href="{{ $rowSource['url'] }}" id="s{{ $for }}-{{ $rowSource['n'] }}"><b class="fwh-no">{{ $rowSource['n'] }}</b><span><b>{{ $rowSource['title'] }}</b>@if ($rowSource['heading'] !== '')<small>{{ $rowSource['heading'] }}</small>@endif</span><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg></a>@endforeach
    <p>{{ __('forumwright::helper.sources'.(collect($sources)->contains(fn ($s) => str_contains($s['url'], '?reply=')) ? '_talk' : '')) }}</p>
</div>
@endif
