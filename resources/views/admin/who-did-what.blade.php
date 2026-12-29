@php
    $looks = ['members' => ['Members', '#2b59c3', 'o-user'], 'roles' => ['Roles and permissions', '#7a4bc2', 'o-key'], 'posts' => ['Posts', '#a35a00', 'o-chat-bubble-left-right'],
        'places' => ['Tags, groups and courses', '#0b7a6f', 'o-hashtag'], 'kb' => ['Knowledge base', '#14713d', 'o-book-open'], 'money' => ['Payments', '#8a5a00', 'o-credit-card'], 'settings' => ['Site and server', '#4d5a70', 'o-cog-6-tooth'], 'other' => ['Extensions', '#a8326b', 'o-puzzle-piece']];
@endphp
<x-filament-panels::page>
    <style>
        .fww{display:flex;flex-direction:column;gap:16px;min-width:0;container-type:inline-size}
        :where(.fww) :where(p,h2,ul){margin:0;padding:0}.fww ul{list-style:none}
        .fww-find{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px}
        .fww-find input,.fww-find select{min-height:44px;font-size:16px}
        .fww-find>*{min-width:0}
        {{-- An iPhone gives a date its own width. --}}
        @@supports (-webkit-touch-callout:none){.fww-find input[type=date]{-webkit-appearance:none;display:flex;align-items:center;width:100%;min-width:0;height:44px}.fww-find input::-webkit-date-and-time-value{text-align:start}}
        .dark .fww-find input{color-scheme:dark}
        .fww-find select{appearance:none;padding-inline-end:34px;text-overflow:ellipsis;background-color:var(--fwa-card);background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%238a94a6' stroke-width='2.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E");background-repeat:no-repeat;background-size:16px;background-position:right 10px center}[dir=rtl] .fww-find select{background-position:left 10px center}
        .fww-day{padding:14px 18px 6px;font-size:14px;font-weight:700;color:var(--fwa-muted)}
        .fww-list .fww-day:not(:first-child){border-top:1px solid var(--fwa-line);margin-top:6px}
        .fww-row{display:grid;grid-template-columns:40px minmax(0,1fr) auto;gap:2px 14px;padding:11px 18px;align-items:start}
        .fww-tile{grid-row:1/span 2;width:40px;height:40px;border-radius:12px;display:grid;place-items:center;color:#fff}.fww-tile svg{width:20px;height:20px}
        .fww-say{font-size:15px;line-height:1.5;align-self:center}
        .fww-more{grid-column:2;color:var(--fwa-muted);font-size:14px;line-height:1.5;overflow-wrap:anywhere}
        .fww-time{color:var(--fwa-muted);font-size:13px;line-height:24px;white-space:nowrap}
        .fww-row:not(:has(.fww-more)) .fww-say,.fww-row:not(:has(.fww-more)) .fww-time{grid-row:1/span 2;align-self:center}
        .fww-none{padding:22px 18px;color:var(--fwa-muted);font-size:15px}.fww-no{margin-top:6px;font-size:14px;color:var(--fwa-text)}
        .fww-list{scroll-margin-top:80px}
        .fww-foot{display:flex;flex-wrap:wrap;align-items:center;gap:10px 16px;padding:14px 18px 16px;margin-top:6px;border-top:1px solid var(--fwa-line)}
        .fww-btn{min-height:44px;padding:0 18px;border-radius:999px;border:1.5px solid var(--fwa-line);background:var(--fwa-card);color:var(--fwa-text);font-weight:700;cursor:pointer}
        @container (max-width:720px){.fww-find{grid-template-columns:repeat(2,minmax(0,1fr))}.fww-row{grid-template-columns:36px minmax(0,1fr);padding:11px 14px;gap:0 12px}.fww-tile{width:36px;height:36px;border-radius:11px;grid-row:1/span 3}.fww-time,.fww-row:not(:has(.fww-more)) .fww-time{grid-column:2;grid-row:auto}.fww-row:not(:has(.fww-more)) .fww-say{grid-row:auto}.fww-time{order:3}.fww-day{padding-inline:14px}.fww-foot{padding-inline:14px}}
    </style>
    <div class="fwa fww">
        <x-forumwright::admin.hero :hero="$hero" />
        <section class="fwa-card fwa-pad" aria-label="Narrow it down">
            <div class="fww-find">
                <div class="fwa-field"><label for="w-kind">What</label><select id="w-kind" wire:model.live="kind"><option value="">Everything</option>@foreach ($money ? $looks : array_diff_key($looks, ['money' => 1]) as $k => $l)<option value="{{ $k }}">{{ $l[0] }}</option>@endforeach</select></div>
                @foreach (['by' => 'Done by', 'about' => 'About member'] as $field => $label)
                    <div class="fwa-field"><label for="w-{{ $field }}">{{ $label }}</label><input id="w-{{ $field }}" type="text" wire:model.live.debounce.500ms="{{ $field }}" placeholder="@handle" dir="ltr" autocapitalize="none" autocomplete="off" spellcheck="false" @isset($wrong[$field]) aria-invalid="true" aria-describedby="w-{{ $field }}-no" @endisset>
                        @isset($wrong[$field])<p id="w-{{ $field }}-no" class="fww-no" role="status">No member has that handle.</p>@endisset</div>
                @endforeach
                <div class="fwa-field"><label for="w-until">Up to</label><input id="w-until" type="date" wire:model.live="until"></div>
            </div>
            @if ($filtered)<button type="button" class="fww-btn" style="margin-top:12px" wire:click="everything">Show everything</button>@endif
        </section>
        <section class="fwa-card fww-list" id="fww-list">
            @if ($sorting)<p class="fww-day" style="font-weight:400">Lines from before the last update are still being sorted, newest first. Some may be missing for a few minutes.</p>@endif
            @forelse ($days as $day => $lines)
                <h2 class="fww-day">{{ $day }}</h2>
                <ul>
                    @foreach ($lines as $line)
                        @php $look = $looks[$line['area']] ?? $looks['other']; @endphp
                        <li class="fww-row" wire:key="line-{{ $line['id'] }}">
                            <span class="fww-tile" style="background:{{ $look[1] }}" title="{{ $look[0] }}">{{ svg('heroicon-'.$look[2], '', ['aria-hidden' => 'true']) }}</span>
                            <p class="fwa-said fww-say" dir="auto">@include('forumwright::admin.partials.said', ['say' => $line['say']])</p>
                            <time class="fww-time" datetime="{{ $line['at']->toIso8601String() }}"><bdi>{{ $line['at']->isoFormat('LT') }}</bdi></time>
                            @if ($line['more'] !== null)<p class="fww-more"><bdi>{{ $line['more'] }}</bdi></p>@endif
                        </li>
                    @endforeach
                </ul>
            @empty
                <p class="fww-none">{{ $older !== null ? 'Nothing here that you can open. There may be more further back.' : ($filtered || $this->before > 0 ? 'Nothing matches.' : 'Nothing yet. What you and your team change shows up here.') }}</p>
            @endforelse
            <div class="fww-foot">
                @if ($older !== null)<button type="button" class="fww-btn" wire:click="older({{ $older }})">Show older</button>@endif
                @if ($this->before > 0)<button type="button" class="fww-btn" wire:click="older(0)">Back to the newest</button>@endif
                <p class="fwa-muted">Lines about tags, groups or articles you can’t open aren’t listed. Times are in {{ $clock === 'UTC' ? 'UTC' : $clock.' time' }}.</p>
            </div>
        </section>
    </div>
</x-filament-panels::page>
