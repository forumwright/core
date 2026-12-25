{{-- The community beside the form (View\Beside). On a phone it's a band above it. $shut: nobody can join right now. --}}
@php
    $beside = app(\Forumwright\View\Beside::class);
    $look = $beside->open() ? $beside->look() : 'house';
    $who = $beside->who();
    $theme = app(\Forumwright\Settings\Theme::class);
@endphp
<aside class="fw-side is-{{ $look }}{{ $beside->open() ? '' : ' is-closed' }}" style="--c: {{ $theme->palette()['light']['accent'] }}">
    @if ($look === 'house')
        {!! $beside->drawing($who['faces'] ?? [], $shut ?? false) !!}
    @elseif ($look === 'picture')
        <img class="fw-side-pic" src="{{ $beside->picture() }}" alt="" fetchpriority="low" decoding="async">
    @endif
    <div class="fw-side-say">
        <a href="{{ route('forumwright.home') }}" class="fw-side-name">
            @if ($theme->hasOwnLogo())
                <img class="fw-side-logo is-lt" src="{{ $theme->logo() }}" alt="{{ $beside->name() }}"><img class="fw-side-logo is-dk" src="{{ $theme->logo(true) }}" alt="{{ $beside->name() }}">
            @else
            @if ($theme->values()['icon'])<img src="{{ $theme->icon(180) }}" alt="" width="52" height="52">@else<span class="fw-side-mark" aria-hidden="true">{{ mb_strtoupper(mb_substr($beside->name(), 0, 1)) }}</span>@endif
            <bdi class="fw-head">{{ $beside->name() }}</bdi>
            @endif
        </a>
        @if ($beside->line() !== '')<p>{{ $beside->line() }}</p>@endif
    </div>
    @if ($who)
        <div class="fw-side-who">
            @if ($look !== 'house')
                <span class="fw-side-faces" aria-hidden="true">@foreach ($who['faces'] as $face)<img src="{{ $face }}" alt="" width="38" height="38" decoding="async">@endforeach</span>
            @endif
            <span><b>{{ trans_choice('forumwright::auth.members', $who['members'], ['count' => \Illuminate\Support\Number::format($who['members'], locale: app()->getLocale())]) }}</b><small>{{ __('forumwright::auth.newest', ['name' => $who['newest']]) }}</small></span>
        </div>
    @endif
</aside>
