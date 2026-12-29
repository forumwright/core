{{-- A word in the row that opens a group: a list, or a wide panel with a column for each heading. --}}
<details class="fw-nav-group {{ $class ?? '' }}" name="fw-nav">
    <summary class="fw-nav-word {{ ($group['on'] ?? false) ? 'is-on' : '' }}">{{ $group['label'] }}<x-fw::icon name="chevron-down" :size="13" /></summary>
@if ($group['wide'] ?? false)
    @php
        $first = ($group['kids'][0]['first'] ?? false) ? $group['kids'][0] : null;
        $columns = \Forumwright\Menu\Menus::columns(array_slice($group['kids'], $first === null ? 0 : 1));
    @endphp
    <div class="fw-card fw-nav-pop is-wide" style="--n:{{ max(1, count($columns)) }}">
        @if ($first !== null)@include('forumwright::partials.menu.tile', ['item' => $first, 'class' => 'is-first'])@endif
        <div class="fw-nav-columns">
            @foreach ($columns as $column)
                <div>
                @foreach ($column as $kid)
                    @if (isset($kid['line']))<hr>
                    @elseif ($kid['url'] === null)<p class="fw-nav-head">{{ $kid['label'] }}</p>
                    @else @include('forumwright::partials.menu.tile', ['item' => $kid, 'class' => ''])
                    @endif
                @endforeach
                </div>
            @endforeach
        </div>
    </div>
@else
    <div class="fw-card fw-nav-pop">@include('forumwright::partials.menu.list', ['kids' => $group['kids']])</div>
@endif
</details>
