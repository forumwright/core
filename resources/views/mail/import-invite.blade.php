<x-mail::message>
# {{ __('forumwright::members.invite_mail_title', ['site' => $site]) }}

{{ __('forumwright::members.invite_mail_body', ['name' => $name, 'site' => $site]) }}

<x-mail::button :url="$url">
{{ __('forumwright::members.invite_mail_button') }}
</x-mail::button>

{{ __('forumwright::members.invite_mail_who', ['handle' => '@'.$handle, 'email' => $email]) }}

<small>{{ __('forumwright::members.invite_mail_not_you') }}</small>
</x-mail::message>
