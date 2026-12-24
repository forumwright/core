<x-mail::message>
@if ($isRequest)
# {{ __('forumwright::messages.mail_request_title', ['name' => $from]) }}

{{ __('forumwright::messages.mail_request_body', ['site' => $site]) }}
@else
# {{ $group !== null ? __('forumwright::messages.mail_group_title', ['name' => $from, 'group' => $group !== '' ? $group : __('forumwright::messages.mail_a_group')]) : __('forumwright::messages.mail_title', ['name' => $from]) }}

@if ($excerpt)
<x-mail::panel>
{{ $excerpt }}
</x-mail::panel>
@elseif ($hasPicture)
{{ __('forumwright::messages.mail_picture') }}
@endif
@endif

<x-mail::button :url="$url">
{{ $isRequest ? __('forumwright::messages.mail_see_request') : __('forumwright::messages.mail_reply') }}
</x-mail::button>

{{ __('forumwright::messages.mail_once') }}

<small>[{{ __('forumwright::messages.mail_unsubscribe') }}]({{ $unsubscribe }}) · [{{ __('forumwright::messages.mail_settings') }}]({{ $settings }})</small>
</x-mail::message>
