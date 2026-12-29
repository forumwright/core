<x-filament-widgets::widget>
    <x-filament::section>
        <x-slot name="heading">Your site</x-slot>
        <dl class="fwd-rows">
            @foreach ($this->rows() as $r)
                <div class="fwd-row">
                    <dt>{{ $r['label'] }}</dt>
                    <dd><span class="fwd-val"><span class="fwd-state fwd-state-{{ $r['state'] }}" aria-hidden="true"></span><span>{{ $r['value'] }}</span></span>@if (! empty($r['hint']))<span class="fwd-hint">{{ $r['hint'] }}</span>@endif
@if (! empty($r['code']))<code class="fwd-code">{{ $r['code'] }}</code>@endif</dd>
                </div>
            @endforeach
        </dl>
        @can('settings.manage')
        <livewire:forumwright.admin.share-picture />
        <div class="fwd-maint">
            <div>
                <p class="fwd-maint-title">Clear cache</p>
                <p class="fwd-muted">Clears every cache, publishes assets again and brings the database up to date. Run it after an update, or when something looks stale.</p>
            </div>
            <x-filament::button color="gray" icon="heroicon-o-arrow-path" wire:click="clearCache" wire:loading.attr="disabled" wire:target="clearCache">
                <span wire:loading.remove wire:target="clearCache">Clear cache</span><span wire:loading wire:target="clearCache">Working…</span>
            </x-filament::button>
        </div>
        @endcan
        @if ($ran !== [])
            <ul class="fwd-ran" role="status">
                @foreach ($ran as $s)
                    <li><span class="fwd-state fwd-state-{{ $s['ok'] ? 'ok' : 'bad' }}" aria-hidden="true"></span>{{ $s['step'] }} <span class="fwd-muted">· {{ $s['ok'] ? number_format($s['ms']).' ms' : 'failed' }}</span></li>
                @endforeach
            </ul>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
