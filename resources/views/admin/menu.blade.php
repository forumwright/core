<x-filament-panels::page>
    <x-forumwright::admin.hero :hero="$hero" />
    <div class="fwm fwm-top" wire:ignore>
        @include('forumwright::admin.partials.appearance-tabs', ['page' => \Forumwright\Admin\Pages\MenuAdmin::class])
        <div class="fwm-sg" id="fwm-sides" role="group" aria-label="{{ __('forumwright::menu.ed.what') }}"></div>
    </div>
    {{-- From here on the browser draws (resources/js/menu-builder.js). Livewire leaves it alone, and only answers. --}}
    <div class="fwm" wire:ignore data-fwm data-id="{{ $this->getId() }}" data-start="{{ json_encode($start, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}">
        <noscript><p class="fwa-card fwa-pad">{{ __('forumwright::menu.ed.needs_js') }}</p></noscript>
    </div>
    @vite(['resources/css/menu-builder.css', 'resources/js/menu-builder.js'])
</x-filament-panels::page>
