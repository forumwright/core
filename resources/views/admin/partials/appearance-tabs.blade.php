@php $strip = \Forumwright\Admin\Pages\Appearance::tabStrip($page); @endphp
@if ($strip !== [])
    <nav class="fwa-tabs" aria-label="Appearance">
        @foreach ($strip as $t)
            <a href="{{ $t['url'] }}" @class(['fwa-tab', 'is-on' => $t['active']]) @if ($t['active']) aria-current="page" @endif>{{ $t['label'] }}@if ($t['badge'])<span class="fwa-tab-badge">{{ $t['badge'] }}</span>@endif</a>
        @endforeach
    </nav>
@endif
