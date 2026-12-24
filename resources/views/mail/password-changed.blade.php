<x-mail::message>
# {{ __('forumwright::members.password_changed_title') }}

{{ __('forumwright::members.password_changed_body', ['name' => $name, 'site' => $site]) }}

{{ __('forumwright::members.password_changed_not_you') }}

<x-mail::button :url="$url">
{{ __('forumwright::members.password_changed_button') }}
</x-mail::button>

{{ __('forumwright::members.password_changed_tell', ['site' => $site]) }}
</x-mail::message>
