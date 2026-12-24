<x-mail::message>
# {{ __('forumwright::members.email_changed_title') }}

{{ __('forumwright::members.email_changed_body', ['name' => $name, 'new' => $new, 'site' => $site]) }}

{{ __('forumwright::members.email_changed_not_you', ['site' => $site]) }}
</x-mail::message>
