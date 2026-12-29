@props(['hero'])
{{-- The band on top of every admin page (see Forumwright\Admin\Hero). In the slot: one main button or link, class "fh-do".
     A page with a drawing of its own puts it in the "map" slot, where the rings would be. --}}
@php
    app(\Forumwright\Admin\Bands::class)->drawn();
    $rings = $hero->shown();
    $list = $hero->steps ? 'ol' : 'ul';
    $id = 'fh-'.substr(md5($hero->area.e($hero->title)), 0, 8);
    $chip = $hero->chip;
    $color = fn (?string $c) => preg_match('/^#[0-9a-f]{6}$/i', (string) $c) ? $c : null;
@endphp
<section {{ $attributes->class(['fh', $hero->area, 'solo' => $rings === [] && ! isset($map)]) }} aria-labelledby="{{ $id }}" @if ($color($hero->tint)) style="--b:color-mix(in srgb,{{ $hero->tint }} 30%,#0b0f18);--g:color-mix(in srgb,{{ $hero->tint }} 55%,#0b0f18)" @endif>
    @if ($hero->cover)<img class="fh-cover" src="{{ $hero->cover }}" alt="">@endif
    <i class="fh-glow"></i>
    <div class="fh-in">
        <div class="fh-say">
            <span class="fh-ico">{{ is_string($hero->icon) ? \Forumwright\Admin\Hero::icon($hero->icon, 28) : $hero->icon }}</span>
            <div>
                @if ($chip)<span class="fh-chip {{ $chip[0] }}">{{ \Forumwright\Admin\Hero::icon(['ok' => 'check', 'wait' => 'exclamation-triangle'][$chip[0]] ?? 'minus', 14) }}{{ $chip[1] }}</span>@endif
                <h2 id="{{ $id }}">{{ $hero->title }}</h2>
                <p>{{ $hero->line }}</p>
            </div>
            {{ $slot }}
        </div>
        @isset($map)
            <div class="fh-map">{{ $map }}</div>
        @elseif ($rings !== [])
            <{{ $list }} class="fh-rings{{ $hero->steps ? ' steps' : '' }}" role="list">
                @foreach ($rings as $r)
                    <li @if ($r['now'] ?? false) aria-current="step" @endif>
                        <span class="fh-ring {{ $r['c'] ?? '' }}{{ match (true) { mb_strlen((string) ($r['v'] ?? '')) > 5 => ' xs', mb_strlen((string) ($r['v'] ?? '')) > 3 => ' sm', default => '' } }}" @isset($r['p']) style="--p:{{ $r['p'] }}" @endisset>
                            @if (isset($r['v']))
                                <bdi @if ($r['serif'] ?? false) style="font-family:Georgia,serif" @endif>{{ $r['v'] }}</bdi>
                            @elseif (isset($r['icon']))
                                {{ \Forumwright\Admin\Hero::icon($r['icon'], 28) }}@if ($r['done'] ?? false)<span class="sr-only">Done:</span>@endif
                            @elseif ($color($r['dot'] ?? null))
                                <span class="fh-dot" style="background:{{ $r['dot'] }}"></span>
                            @elseif (isset($r['img']))
                                <img src="{{ $r['img'] }}" alt="" width="40" height="40">
                            @endif
                        </span>
                        <span>{!! ($r['todo'] ?? false) ? '<span class="sr-only">Still to do:</span> ' : '' !!}{{ $r['t'] }}</span>
                    </li>
                @endforeach
            </{{ $list }}>
        @endif
    </div>
</section>
