{{-- "Powered by Forumwright": only the name is the link. The version is for who may open the admin: to everyone else it would tell which sites still miss a security update. --}}
@php
    [$before, $after] = explode('|', __('forumwright::ui.powered_by', ['name' => '|']), 2) + ['', ''];
    $version = \Forumwright\Update\Updates::current();
@endphp
<span class="inline-flex min-h-11 items-center whitespace-pre-wrap">{{ $before }}<a href="{{ config('forumwright.support_url') }}" referrerpolicy="no-referrer" class="inline-flex min-h-11 items-center font-semibold text-fw-muted underline underline-offset-2 hover:text-fw-text">Forumwright</a>{{ $after }}</span>
{{-- On phones it has a line of its own, clear of the chat button. --}}
@if ($version !== 'development' && ($viewer ?? null)?->can('admin.access'))<bdi class="basis-full sm:-ms-2.5 sm:basis-auto">{{ $version }}</bdi>@endif
