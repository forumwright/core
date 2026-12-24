<x-mail::message>
{{ __('forumwright::notifications.mail_hello', ['name' => $name]) }}

{{ $news }}

<x-mail::button :url="$url">
{{ __('forumwright::notifications.mail_open') }}
</x-mail::button>
</x-mail::message>
