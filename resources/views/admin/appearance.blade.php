<x-filament-panels::page>
    <x-forumwright::admin.hero :hero="$hero" />
    @include('forumwright::admin.partials.appearance-tabs', ['page' => \Forumwright\Admin\Pages\Appearance::class])
    <div class="fwa-cols fwa-cols-wide">
        <form wire:submit="save" class="fwa-stack">
            {{ $this->form }}
            <x-filament::section>
                <x-slot name="heading">Readable shades</x-slot>
                <div class="fwa-actions">
                    <span class="fwa-note" style="display:inline-flex;align-items:center;gap:8px"><span style="width:18px;height:18px;border-radius:50%;box-shadow:0 0 0 1px rgb(0 0 0/.1);background: {{ $contrast['light'] }}"></span>On light {{ $contrast['light'] }} · {{ $contrast['lightRatio'] }}:1</span>
                    <span class="fwa-note" style="display:inline-flex;align-items:center;gap:8px"><span style="width:18px;height:18px;border-radius:50%;box-shadow:0 0 0 1px rgb(0 0 0/.1);background: {{ $contrast['dark'] }}"></span>On dark {{ $contrast['dark'] }} · {{ $contrast['darkRatio'] }}:1</span>
                </div>
                @if ($contrast['changed'])<p class="fwa-note" style="margin-top:8px">Your color is a little light to read on white, so text and links use the darker shade.</p>@endif
            </x-filament::section>
            <div class="fwa-actions">
                <x-filament::button type="submit">Save</x-filament::button>
                @if ($hasIcon)<x-filament::button color="gray" wire:click="resetIcon" type="button">Use the Forumwright icon</x-filament::button>@endif
            </div>
            <livewire:forumwright.admin.share-picture :show="true" />
        </form>
        {{-- The real site, with the unsaved draft: reloads as you change things. --}}
        <div class="fwa-sticky" x-data x-on:fw-theme-preview.window="$refs.frame.contentWindow.location.reload()">
            <div class="fwa-preview-bar"><span>Live preview</span><span>Only you see this until you save</span></div>
            <iframe x-ref="frame" src="{{ url('/').'?fw_theme_preview=1' }}" title="Live preview" class="fwa-preview" loading="lazy"></iframe>
        </div>
    </div>
</x-filament-panels::page>
