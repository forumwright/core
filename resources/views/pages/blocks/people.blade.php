@if ($people->isNotEmpty() || $d->editing)
<div class="pb-w {{ $layout === 'faces' ? 'pb-split' : '' }}">
    <div class="pb-head-one">{{ $d->heading($c['heading']) }}{{ $d->line($c['line']) }}</div>
    @if ($people->isEmpty())<p class="pb-card pb-none">{{ __('forumwright::pages.none_people') }}</p>@endif
    <div class="pb-ppl is-{{ $layout }}">
        @foreach ($people as $rowPerson)
            <a href="{{ $rowPerson->profileUrl() }}" class="{{ $layout === 'cards' ? 'pb-card' : '' }}">@include('forumwright::partials.avatar', ['user' => $rowPerson, 'size' => $layout === 'cards' ? 56 : 84])<span class="pb-ppl-n">{{ $rowPerson->display_name }}</span>@if ($layout === 'cards' && $rowPerson->bio)<span class="pb-mu">{{ \Illuminate\Support\Str::limit(\Forumwright\Content\RichText::plain($rowPerson->bio), 90) }}</span>@endif</a>
        @endforeach
    </div>
</div>
@endif
