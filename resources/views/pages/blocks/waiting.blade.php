@if ($posts->isNotEmpty() || $d->editing)
<div class="pb-w">
    @include('forumwright::pages.head')
    @if ($posts->isEmpty())<p class="pb-card pb-none">{{ __('forumwright::pages.none_waiting') }}</p>@endif
    <div class="pb-g3">
        @foreach ($posts as $rowPost)
            <a href="{{ $rowPost->url() }}" class="pb-card pb-wait"><span class="pb-waits">{{ $d->icon('clock', 15, 2.4) }}{{ __('forumwright::pages.waiting_for', ['time' => $rowPost->created_at?->diffForHumans(null, true)]) }}</span><span class="pb-wait-t">{{ $rowPost->title }}</span>@if ($rowPost->author)<span class="pb-by">@include('forumwright::partials.avatar', ['user' => $rowPost->author, 'size' => 32]){{ $rowPost->author->display_name }}</span>@endif</a>
        @endforeach
    </div>
</div>
@endif
