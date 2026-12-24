<x-mail::message>
# {{ __('forumwright::inbound.not_posted_title') }}

{{ $reason }}
@if ($typed !== '')

{{ __('forumwright::inbound.not_posted_wrote') }}

<x-mail::panel>
{{ $typed }}
</x-mail::panel>
@endif

<x-mail::button :url="$url">
{{ __('forumwright::inbound.not_posted_open') }}
</x-mail::button>
</x-mail::message>
