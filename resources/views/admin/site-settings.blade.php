<x-filament-panels::page>
    @isset($hero)<x-forumwright::admin.hero :hero="$hero" />@endisset
    <form wire:submit="save" style="display: grid; gap: 1.5rem">
        {{ $this->form }}
        <div>
            <x-filament::button type="submit">Save</x-filament::button>
        </div>
    </form>
    <livewire:forumwright.admin.share-picture />
</x-filament-panels::page>
