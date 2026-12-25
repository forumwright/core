{{-- Under Admin → Site → Time zone: what it's for, and the zone this browser says, one press away (Chrome says Calcutta for Kolkata: name() makes both the same). --}}
<span x-data="{ here: Intl.DateTimeFormat().resolvedOptions().timeZone ?? '', name(z) { try { return Intl.DateTimeFormat('en', { timeZone: z }).resolvedOptions().timeZone } catch { return z } } }">
    For guests, for members whose own time zone we don’t know yet, and for the day a course opens.
    <template x-if="here.includes('/') && here !== name($wire.data.time_zone || 'UTC')"><span>Your browser says you’re in <span x-text="here.split('/').pop().replaceAll('_', ' ')"></span>: <button type="button" x-on:click="$wire.useZone(here)" style="font-weight: 600; text-decoration: underline">use that</button>.</span></template>
    @if ($moves)<strong style="display: block; margin-top: 4px" role="status">{{ $moves }}</strong>@endif
</span>
