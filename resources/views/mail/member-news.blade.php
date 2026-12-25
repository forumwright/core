<x-mail::message>
{{ __('forumwright::notifications.mail_hello', ['name' => $name]) }}

{{ $news }}

<x-mail::button :url="$url">
{{ __('forumwright::notifications.mail_open') }}
</x-mail::button>
@if ($cancel)

[{{ __('forumwright::notifications.mail_cancel') }}]({{ $cancel }})
@endif
</x-mail::message>
