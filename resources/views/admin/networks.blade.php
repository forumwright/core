<x-filament-panels::page>
    @include('forumwright::admin.networks-styles')
    <div class="fwn">
        <x-forumwright::admin.hero :hero="$hero">
            @if ($live !== [])
                <x-slot:map>@include('forumwright::admin.network-fan')</x-slot:map>
                <div class="fwn-key" aria-hidden="true"><span><i></i>Going out</span><span><i class="is-i"></i>Coming in</span></div>
            @endif
        </x-forumwright::admin.hero>

        @foreach ($rows as $row)
            @foreach ($troubles[$row['key']] ?? [] as $says)<p class="fwn-badly" role="alert">{{ $row['name'] }}, {{ $says }} <a href="{{ $row['url'] }}" style="color:inherit;text-decoration:underline">See what to do</a></p>@endforeach
        @endforeach

        <section class="fwn-card" x-data="@include('forumwright::admin.network-way-state')"><div x-data="{ open: '' }">
            <div class="fwn-grid fwn-cols"><h2 class="fwn-h">What each one allows</h2>@foreach ($columns as $col)<span>{{ $col }}</span>@endforeach<span></span></div>
            @foreach ($rows as $row)
                @php
                    $key = $row['key'];
                    $rowPairs = $pairs[$key] ?? [];
                    $kinds = array_count_values(array_column($rowPairs, 'way'));
                    $rowGoes = match (true) { ! $row['on'] || ($row['pro'] && $rowPairs === []) => null, ! $row['pro'] => 'both', count($kinds) === 1 => (string) array_key_first($kinds), default => 'mixed' };
                    $differ = count($kinds) > 1 ? implode(', ', array_map(fn ($w) => $kinds[$w].' '.\Forumwright\Networks\Networks::WAYS[$w], array_values(array_filter(array_keys(\Forumwright\Networks\Networks::WAYS), fn ($w) => isset($kinds[$w]))))) : null;
                    $off = ['out' => 3, 'in' => 2][$rowGoes] ?? null; // who can't start one here, or gets no answers, while it goes one way
                @endphp
                <div class="fwn-net" wire:key="net-{{ $key }}" x-bind:class="open === '{{ $row['key'] }}' && 'is-open'">
                    <div class="fwn-grid">
                        <div class="fwn-who">
                            <button type="button" class="fwn-more" aria-expanded="false" x-bind:aria-expanded="open === '{{ $row['key'] }}'" aria-controls="fwn-{{ $row['key'] }}" x-on:click="open = open === '{{ $row['key'] }}' ? '' : '{{ $row['key'] }}'">@include('forumwright::admin.network-logo', ['key' => $row['key'], 's' => 40])<span><b>{{ $row['name'] }}</b>@if ($way = $ways[$row['key']] ?? null)<small>{{ $way }}</small>@endif</span></button>
                            <span class="fwn-chip {{ $row['pro'] ? 'is-pro' : 'is-free' }}">{{ $row['pro'] ? 'Pro' : 'Free' }}</span>
                        </div>
                        @if ($rowGoes !== null)
                            <div class="fwn-dirs is-net">
                                @if ($rowPairs !== [] && $may)
                                    @include('forumwright::admin.network-way', ['id' => $key, 'way' => $rowGoes, 'of' => $row['name'], 'network' => $key, 'count' => count($rowPairs), 'save' => "\$wire.direct('{$key}', way, null, ".($differ === null ? 'false' : 'true').')'])
                                @else
                                    <span class="fwn-way is-fixed">@include('forumwright::admin.network-way-icon', ['way' => $rowGoes])<span>{{ \Forumwright\Networks\Networks::WAYS[$rowGoes] ?? 'Mixed' }}</span></span>
                                @endif
                            </div>
                        @endif
                        @foreach ($row['allows'] as $i => $can)
                            @continue($rowGoes !== null && $i < 2)
                            @php $can = $i === $off ? 'n' : $can; @endphp
                            <div class="fwn-cell"><span class="fwn-lab">{{ $columns[$i] }}</span><span class="fwn-can is-{{ $can }}">{{ $i === $off ? 'Off' : ['y' => 'Yes', 'l' => 'With limits', 'n' => 'No', 'p' => 'Paid'][$can] }}</span></div>
                        @endforeach
                        <div class="fwn-end">
                            @if ($row['on'])
                                <a class="fwn-on" href="{{ $row['url'] }}" aria-label="{{ $row['name'] }} is connected. Open its settings"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>Connected</a>
                            @elseif ($row['url'] === null)
                                <span class="fwn-soon">Coming soon</span>
                            @else
                                <a class="fwn-btn" href="{{ $row['url'] }}" aria-label="Connect {{ $row['name'] }}">Connect</a>
                            @endif
                        </div>
                    </div>
                    <div id="fwn-{{ $key }}" x-show="open === '{{ $key }}'" x-cloak>
                        @if ($rowPairs !== [])
                            <div class="fwn-pairs" x-data="{ all: false }">
                                <div class="fwn-pairs-h" aria-hidden="true"><span>Tag</span><span>{{ $key === 'telegram' ? 'Group' : 'Channel' }}</span><span>Direction</span></div>
                                <ul>
                                    @foreach ($rowPairs as $n => $rowPair)
                                        <li wire:key="way-{{ $rowPair['id'] }}" @if ($n >= 8) x-show="all" x-cloak @endif>
                                            <b><bdi>{{ $rowPair['tag'] }}</bdi></b><span><bdi>{{ $rowPair['place'] }}</bdi></span>
                                            <div class="fwn-dirs">
                                                @if ($may)
                                                    @include('forumwright::admin.network-way', ['id' => 'p'.$rowPair['id'], 'way' => $rowPair['way'], 'of' => $rowPair['tag'].' and '.$rowPair['place'], 'network' => $key, 'differ' => null, 'save' => "\$wire.direct('{$key}', way, {$rowPair['id']})"])
                                                @else
                                                    <span class="fwn-way is-fixed">@include('forumwright::admin.network-way-icon', ['way' => $rowPair['way']])<span>{{ \Forumwright\Networks\Networks::WAYS[$rowPair['way']] }}</span></span>
                                                @endif
                                            </div>
                                        </li>
                                    @endforeach
                                </ul>
                                @if ($may || count($rowPairs) > 8)
                                    <div class="fwn-pairs-f">@if (count($rowPairs) > 8)<button type="button" x-show="! all" x-on:click="all = true">Show all {{ count($rowPairs) }}</button>@endif @if ($may)<a href="{{ $row['url'] }}">Add or remove pairs</a>@endif</div>
                                @endif
                            </div>
                        @endif
                        <p class="fwn-text fwn-mu">{{ $row['text'] }}@if ($row['on'] && ! $row['pro']) It always goes both ways: people there can answer whatever reaches them. What goes out is set on the <a href="{{ $row['url'] }}">Federation page</a>.@endif</p>
                    </div>
                </div>
            @endforeach
        </div></section>

        <section class="fwn-card fwn-light">
            <svg width="112" height="112" viewBox="0 0 112 112" fill="none" role="img" aria-label="At most 20 seconds of each minute"><circle cx="56" cy="56" r="47" stroke="var(--n-line)" stroke-width="11"/><circle cx="56" cy="56" r="47" stroke="var(--n-go)" stroke-width="11" stroke-linecap="round" stroke-dasharray="98.4 295.3" transform="rotate(-90 56 56)"/><text x="56" y="60" text-anchor="middle" font-size="25" font-weight="800" fill="var(--n-tx)">20 s</text><text x="56" y="77" text-anchor="middle" font-size="12" font-weight="600" fill="var(--n-mu)">a minute</text></svg>
            <div>
                <div class="fwn-lt"><h2 class="fwn-h">Light on your server</h2><p class="fwn-mu" style="margin-top:5px">{{ $pace['live'] ? 'All networks together work at most 20 seconds of each minute. What’s left waits for the next.' : 'All networks share one short run a minute. What’s left waits for the next.' }}</p><p class="fwn-mu" style="margin-top:5px">{{ $pace['worker'] ? 'What’s written here goes out within seconds.' : 'What’s written here goes out within a minute.' }} {{ $pace['live'] ? 'Answers come in within seconds while people talk, and within a minute after a quiet time.' : 'Answers come in within a minute.' }}</p></div>
                <ul>
                    @foreach ([['Pages never wait', 'Nothing outside is asked while someone opens a page.', 'M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12zM12 9a3 3 0 1 1 0 6 3 3 0 0 1 0-6z'], ['Off costs nothing', 'A network you don’t connect adds no work at all.', 'M12 3.5a8.5 8.5 0 1 0 0 17 8.5 8.5 0 0 0 0-17zM6 6l12 12'], ['Pictures stay there', 'They aren’t copied to your disk. What’s gone is forgotten after 30 days.', 'M5 6c0-3 14-3 14 0v12c0 3-14 3-14 0zM5 6c0 3 14 3 14 0M5 12c0 3 14 3 14 0']] as [$t, $x, $d])
                        <li><span class="fwn-ico"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $d }}"/></svg></span><div><b>{{ $t }}</b><span>{{ $x }}</span></div></li>
                    @endforeach
                </ul>
            </div>
        </section>
    </div>
</x-filament-panels::page>
