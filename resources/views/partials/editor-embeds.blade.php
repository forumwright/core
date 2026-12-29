{{-- One expression, no @if: Livewire puts a comment around every @if of its pages, and here that would land in the middle of a tag. --}}
{!! app(\Forumwright\Embeds\Embeds::class)->on() ? 'data-embeds-url="'.e(route('forumwright.embeds.look')).'" data-embeds="'.e(json_encode(__('forumwright::embeds.writing'))).'"'.(($page ?? false) ? ' data-embeds-page' : '') : '' !!}
