@foreach ($say as $part)@if (is_string($part)){{ $part }}@elseif ($part[1] !== null)<a href="{{ $part[1] }}"><bdi>{{ $part[0] }}</bdi></a>@else<b><bdi>{{ $part[0] }}</bdi></b>@endif
@endforeach
