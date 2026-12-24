{{-- No tag at all: nobody can post. Whoever may make one gets the way there, everybody else hears whose turn it is. --}}
@php $mine = \Forumwright\Admin\Resources\Tags\TagsResource::canViewAny(); @endphp
<p class="text-sm text-fw-muted">{{ __($mine ? 'forumwright::discussions.no_tags_yours' : 'forumwright::discussions.no_tags_yet') }}</p>
@if ($mine)<p class="mt-2.5"><x-fw::button size="small" icon="plus" href="{{ \Forumwright\Admin\Resources\Tags\TagsResource::getUrl(panel: 'admin') }}">{{ __('forumwright::discussions.make_first_tag') }}</x-fw::button></p>@endif
