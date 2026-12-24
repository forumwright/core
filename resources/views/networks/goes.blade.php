{{-- "Also goes to": one tick per network. $live: inside Livewire, which keeps the ticks itself. --}}
@if ($goes !== [])
    @include('forumwright::networks.styles')
    <fieldset class="fw-goes" @isset($live) wire:key="goes-{{ implode('-', array_column($goes, 'key')) }}" @endisset>
        <legend class="sr-only">{{ __('forumwright::networks.also_goes_to') }}</legend>
        <span class="fw-goes-title" aria-hidden="true">{{ __('forumwright::networks.also_goes_to') }}</span>
        @foreach ($goes as $rowNet)
            <label wire:key="goes-{{ $rowNet['key'] }}-{{ $rowNet['on'] ? 1 : 0 }}">
                @isset($live)
                    <input type="checkbox" @checked($rowNet['on']) wire:click="sendTo('{{ $rowNet['key'] }}', $event.target.checked)">
                @else
                    <input type="checkbox" name="goes[]" value="{{ $rowNet['key'] }}" @checked($rowNet['on'])>
                @endisset
                <span><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>{{ $rowNet['name'] }}</span>
            </label>
            @empty($live)<input type="hidden" name="offered[]" value="{{ $rowNet['key'] }}">@endempty
        @endforeach
        @if (array_filter($goes, fn ($g) => $g['ask']))<p class="fw-goes-note">{{ __('forumwright::networks.ticking') }}</p>@endif
    </fieldset>
@endif
