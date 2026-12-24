<x-mail::message>
{{ $intro }}

@foreach ($lines as $line)
- [{{ $line['text'] }}]({{ $line['url'] }})
@endforeach
@if ($more > 0)
- …{{ '+'.$more }}
@endif

<x-mail::button :url="$url">
{{ __('forumwright::notifications.digest_open') }}
</x-mail::button>

<small>{{ $why }} [{{ __('forumwright::notifications.digest_unsubscribe') }}]({{ $unsubscribe }})</small>
</x-mail::message>
