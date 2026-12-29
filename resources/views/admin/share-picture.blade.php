<div>
    @if ($wanted)
        {{ \Forumwright\Settings\Theme::fontFaces("'Instrument Sans'") }}
        <div wire:key="{{ $wanted['mark'] }}" wire:ignore hidden x-data x-init="$dispatch('fw-draw-share', { wire: $wire, words: @js($wanted) })"></div>
    @endif
    @if ($svg !== null)<div wire:key="{{ $logo }}" wire:ignore hidden x-data x-init="$dispatch('fw-draw-logo', { wire: $wire, of: @js($logo), svg: @js($svg) })"></div>@endif
    @if ($show && ($large || ($logo !== null && $svg === null)))<p class="fwa-note" style="margin-bottom:14px">Emails show your community’s name, not your logo: {{ $large ? 'this server can’t make a picture of it. It may be too large: upload one that’s at most 2,000 pixels wide.' : 'this server can’t make a picture of it. Ask your host to turn on PHP’s “gd” extension.' }}</p>@endif
    @if ($show)
        <x-filament::section>
            <x-slot name="heading">When someone shares your community</x-slot>
            <img src="{{ $url }}" alt="The picture that links to your community show" width="{{ \Forumwright\Settings\ShareImage::WIDTH }}" height="{{ \Forumwright\Settings\ShareImage::HEIGHT }}" loading="lazy" style="display:block;width:100%;height:auto;border-radius:12px">
            <p class="fwa-note" style="margin-top:10px">{{ $says }}</p>
        </x-filament::section>
    @endif
</div>
