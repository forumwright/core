{{-- Pick a time zone by city or country. It sends a name such as "Asia/Tokyo", or nothing. A default is never changed, also when it's an older name.
     In your request, check it with new Forumwright\Members\ZoneRule and keep what Zones::find($name) gives.
     A select with every zone; resources/js/time-zone.js makes a search field of it, which also shows what time it is there. --}}
@aware(['name' => null])
@props(['name' => null, 'value' => null, 'placeholder' => null])
@php
    use Forumwright\Members\Zones;
    if (! \Forumwright\View\Kit::live($attributes)) { $value = \Forumwright\View\Kit::old($name, $value); }
    $value = is_scalar($value) ? (string) $value : '';
    $own = $value !== '' && Zones::known($value) === null;
    $words = ['type' => __('forumwright::toolkit.zone_search'), 'list' => __('forumwright::toolkit.zones'), 'none' => __('forumwright::toolkit.zone_none'), 'one' => __('forumwright::toolkit.match'), 'many' => __('forumwright::toolkit.matches')];
@endphp
<div class="fwk-zone" data-fwk-zone="{{ json_encode($words, JSON_UNESCAPED_UNICODE) }}">
    <select {{ $attributes->class('fw-input fwk-input')->merge(array_filter(['name' => $name], fn ($v) => $v !== null)) }}>
        @if ($value === '' || $placeholder !== null)<option value="">{{ $placeholder ?? '' }}</option>@endif
        @if ($own)<option value="{{ $value }}" selected>{{ Zones::city(Zones::find($value) ?? $value) }}</option>@endif
        @foreach (Zones::all() as $z)<option value="{{ $z['id'] }}" data-away="{{ $z['away'] }}"@if ($z['main']) data-main="{{ $z['main'] }}"@endif @selected($z['id'] === $value)>{{ $z['city'] }}@if ($z['country'] !== ''), {{ $z['country'] }}@endif</option>@endforeach
    </select>
    <div class="fwk-search" wire:ignore></div>
</div>
