{{-- Where else this discussion is: a card beside it, and one row of marks on a phone. --}}
@if ($outside['on'] !== [])
    @if (! empty($row))
        <div class="flex flex-wrap items-center gap-x-3 px-1 lg:hidden"><span class="flex-1 text-[15px] font-bold text-fw-text">{{ __('forumwright::networks.also_on') }}</span>
            @foreach ($outside['on'] as $rowNet)
                @if ($rowNet['url'])<a href="{{ $rowNet['url'] }}" target="_blank" rel="noopener nofollow" class="grid size-11 place-items-center" aria-label="{{ $rowNet['name'] }}">@include('forumwright::networks.logo', ['key' => $rowNet['key'], 's' => 36])</a>
                @else<span class="grid size-11 place-items-center"><span class="sr-only">{{ $rowNet['name'] }}</span>@include('forumwright::networks.logo', ['key' => $rowNet['key'], 's' => 36])</span>@endif
            @endforeach
        </div>
    @else
        <section class="fw-card hidden p-4 lg:block">
            <h2 class="mb-1 font-bold text-fw-text">{{ __('forumwright::networks.talked_about') }}</h2>
            <ul class="fw-net-list">
                @foreach ($outside['on'] as $rowNet)
                    <li>@if ($rowNet['url'])<a href="{{ $rowNet['url'] }}" target="_blank" rel="noopener nofollow">@else<div>@endif
                        @include('forumwright::networks.logo', ['key' => $rowNet['key'], 's' => 36])<span><b class="block text-[15px]">{{ $rowNet['name'] }}</b><span class="block text-[13px] text-fw-muted">{{ trans_choice('forumwright::networks.replies_there', $rowNet['replies'], ['count' => number_format($rowNet['replies'])]) }}</span></span>
                    @if ($rowNet['url'])<svg class="fw-net-out" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 17 17 7M9 7h8v8"/></svg></a>@else</div>@endif</li>
                @endforeach
            </ul>
        </section>
    @endif
@endif
