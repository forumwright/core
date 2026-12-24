@props(['title', 'id', 'show' => false])
<dialog {{ $attributes->class('fwk-dialog')->merge(['id' => $id, 'aria-labelledby' => $id.'-title']) }} data-fwk="dialog" @if ($show) data-fwk-show @endif wire:ignore.self>
    <div class="fwk-dialog-top"><h2 id="{{ $id }}-title" tabindex="-1">{{ $title }}</h2><x-fw::button look="quiet" icon="close" :label="__('forumwright::ui.close')" data-fw-dismiss /></div>
    <div class="fwk-dialog-in">{{ $slot }}</div>
    @isset($actions)<div class="fwk-dialog-end">{{ $actions }}</div>@endisset
</dialog>
