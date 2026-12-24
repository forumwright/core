<x-mail::message>
# {{ __('forumwright::members.email_confirm_title') }}

{{ __('forumwright::members.email_confirm_body', ['name' => $name, 'email' => $email, 'site' => $site]) }}

<x-mail::button :url="$url">
{{ __('forumwright::members.email_confirm_button') }}
</x-mail::button>

<small>{{ __('forumwright::members.email_confirm_not_you') }}</small>
</x-mail::message>
