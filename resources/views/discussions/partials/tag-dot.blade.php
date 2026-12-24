@php $size = $size ?? 36; @endphp
<span aria-hidden="true" class="grid shrink-0 place-items-center font-extrabold text-white" style="inline-size: {{ $size }}px; block-size: {{ $size }}px; border-radius: {{ (int) round($size * 0.32) }}px; background: {{ $tag->color }}; font-size: {{ (int) round($size * 0.42) }}px">#</span>
