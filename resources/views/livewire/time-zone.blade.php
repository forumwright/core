@php $lang = str_replace('_', '-', app()->getLocale()); @endphp
<section class="fw-card fw-zone mt-5 overflow-hidden p-0" aria-labelledby="n-zone" data-fw-zone-card
    x-data="{
        now: Date.now(), timer: null,
        clock(away) { return new Intl.DateTimeFormat('{{ $lang }}', { timeStyle: 'short', timeZone: 'UTC' }).format(this.now + away * 60000) },
        here() { try { return Intl.DateTimeFormat().resolvedOptions().timeZone ?? '' } catch { return '' } },
        init() { this.timer = setInterval(() => { this.now = Date.now() }, 10000) }, destroy() { clearInterval(this.timer) },
    }">
    @assets @vite('resources/css/zone.css') @endassets
    <div class="fw-zone-top">
        <h2 id="n-zone">{{ __('forumwright::zones.title') }}</h2>
        <time class="fw-zone-clock" x-text="clock({{ $now->utcOffset() }})">{{ $now->isoFormat('LT') }}</time>
        <p><b>{{ $city }}</b>{{ $now->isoFormat('dddd, LL') }}</p>
    </div>
    <div class="fw-zone-in">
        <label class="fw-zone-pick">
            <input type="radio" name="time_zone_how" value="device" @checked(! $fixed) x-on:change="$wire.device(here())">
            <span><b>{{ __('forumwright::zones.device') }}</b><span>{{ __('forumwright::zones.device_help') }}</span></span>
        </label>
        <label class="fw-zone-pick">
            <input type="radio" name="time_zone_how" value="fixed" @checked($fixed) x-on:change="$wire.choose(@js($zone))">
            <span><b>{{ __('forumwright::zones.fixed') }}</b><span>{{ __('forumwright::zones.fixed_help') }}</span></span>
        </label>
        @if ($fixed)
            <div wire:key="zone-list"><x-fw::time-zone :value="$zone" x-on:change="$wire.choose($event.target.value)" aria-labelledby="n-zone" /></div>
        @endif
        <p class="fw-zone-note">{{ __('forumwright::zones.note') }}</p>
        <p class="fw-zone-saved" role="status" aria-live="polite">@if ($saved){{ __('forumwright::zones.saved', ['city' => $city]) }}@endif</p>
    </div>
</section>
