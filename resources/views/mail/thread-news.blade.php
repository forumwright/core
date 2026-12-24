<x-mail::message>
@foreach ($lines as $one)
**{{ $one['name'] }}** {{ __('forumwright::inbound.said_in', ['site' => $site]) }}

{{ $one['text'] }}

@endforeach
@if ($more > 0)
{{ trans_choice('forumwright::inbound.more', $more, ['count' => $more]) }}

@endif
<small>{{ __('forumwright::inbound.marker') }}<br>
[{{ __('forumwright::inbound.open') }}]({{ $url }})
· [{{ __('forumwright::notifications.digest_unsubscribe') }}]({{ $unsubscribe }})</small>
</x-mail::message>
