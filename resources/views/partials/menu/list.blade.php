@foreach ($kids as $kid)
@if (isset($kid['line']))
<hr>
@elseif ($kid['url'] === null)
<p class="fw-nav-head">{{ $kid['label'] }}</p>
@else
<a href="{{ $kid['url'] }}" @if ($kid['active']) aria-current="page" @endif @if ($kid['tab'] ?? false) target="_blank" rel="noopener" @endif class="fw-nav-item"><span class="fw-nav-icon">{{ \Forumwright\View\Icons::orPlain($kid['icon'], 18) }}</span><span>{{ $kid['label'] }}@include('forumwright::partials.menu.tab', ['item' => $kid])</span></a>
@endif
@endforeach
