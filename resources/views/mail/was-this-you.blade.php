<x-mail::message>
# {{ __($look ? 'forumwright::inbound.look_first_title' : 'forumwright::inbound.was_this_you_title') }}

{{ __($look ? 'forumwright::inbound.look_first_body' : 'forumwright::inbound.was_this_you_body', ['title' => $title, 'sender' => $from]) }}

<x-mail::panel>
{{ $typed }}
</x-mail::panel>

<x-mail::button :url="$url">
{{ __('forumwright::inbound.was_this_you_open') }}
</x-mail::button>

{{ __('forumwright::inbound.was_this_you_after', ['days' => $days]) }}
</x-mail::message>
