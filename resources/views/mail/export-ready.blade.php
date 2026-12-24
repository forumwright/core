<x-mail::message>
# {{ __('forumwright::members.export_mail_title') }}

{{ __('forumwright::members.export_mail_body', ['name' => $name, 'days' => $days]) }}

<x-mail::button :url="$url">
{{ __('forumwright::members.export_mail_button') }}
</x-mail::button>

<small>{{ __('forumwright::members.export_mail_not_you') }}</small>
</x-mail::message>
