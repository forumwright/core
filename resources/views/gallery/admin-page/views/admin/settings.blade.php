<x-filament-panels::page>
    <form wire:submit="save">
        {{ $this->form }}
        <div style="margin-block-start: 24px">
            <x-filament::button type="submit">Save</x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
