@php $news = $this->news(); @endphp
<x-filament-widgets::widget>
    <x-filament::section>
        <x-slot name="heading">News from Forumwright</x-slot>
        <x-slot name="afterHeader"><a class="fwd-link" href="https://community.forumwright.com/t/announcements" target="_blank" rel="noopener">All news</a></x-slot>
        @if ($news['items'] === [])
            <div class="fwd-empty">
                <p class="fwd-empty-title">{{ $news['at'] ? 'No announcements yet.' : 'News is on its way.' }}</p>
                <p class="fwd-muted">New releases, security notes and what’s coming next show here. They’re checked every hour.</p>
            </div>
        @else
            <ul class="fwd-news">
                @foreach ($news['items'] as $i)
                    <li>
                        <a href="{{ $i['url'] }}" target="_blank" rel="noopener" class="fwd-news-title">{{ $i['title'] }}</a>
                        @if ($i['date'])<span class="fwd-muted fwd-news-date">{{ \Illuminate\Support\Carbon::parse($i['date'])->toFormattedDateString() }}</span>@endif
                        @if ($i['summary'] !== '')<p class="fwd-muted fwd-news-sum">{{ $i['summary'] }}</p>@endif
                    </li>
                @endforeach
            </ul>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
