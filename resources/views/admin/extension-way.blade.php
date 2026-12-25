{{-- Extensions › Badges, and its other pages. The side menu has only our own places. --}}
@php
    $extName = app(\Forumwright\Extensions\ExtensionManager::class)->all()[$id]->name ?? $id;
    $its = app(\Filament\Navigation\NavigationManager::class)->of($id);
    $first = $its[0] ?? null;
@endphp
<div class="fwa fwa-way">
    <nav aria-label="Where you are"><a href="{{ \Forumwright\Admin\Pages\Extensions::getUrl() }}">Extensions</a><span aria-hidden="true">›</span>@if ($first !== null && ! in_array($first['class'], $here, true))<a href="{{ $first['url'] }}">{{ $extName }}</a>@else<span>{{ $extName }}</span>@endif</nav>
    @if (count($its) > 1)
        <nav class="fwa-way-tabs" aria-label="{{ $extName }}">@foreach ($its as $one)<a href="{{ $one['url'] }}" @if (in_array($one['class'], $here, true)) aria-current="page" x-data x-init="$el.scrollIntoView({ inline: 'center', block: 'nearest' })" @endif>{{ $one['label'] }}@if (filled($one['badge']))<span class="fwa-way-n" @if ($one['tip']) title="{{ $one['tip'] }}" @endif>{{ $one['badge'] }}</span>@endif</a>@endforeach</nav>
    @endif
</div>
