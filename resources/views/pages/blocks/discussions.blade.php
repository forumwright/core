@php
    $lead = $layout === 'list' ? $posts->first() : null;
    $rest = $lead ? $posts->slice(1) : $posts;
    $place = fn ($p) => $p->isDiscussion() ? $p->tags->first() : $p->group;
@endphp
@if ($posts->isNotEmpty() || $d->editing)
<div class="pb-w">
    @include('forumwright::pages.head', ['more' => $c['all'] ? $link : null, 'words' => __('forumwright::pages.all_discussions')])
    @if ($posts->isEmpty())<p class="pb-card pb-none">{{ __($gone ? 'forumwright::pages.none_tag' : 'forumwright::pages.none_discussions') }}</p>
    @elseif ($layout === 'cards')
        <div class="pb-g3">@foreach ($posts as $rowPost)@include('forumwright::pages.talk-card', ['p' => $rowPost, 'place' => $place($rowPost), 'small' => true])@endforeach</div>
    @else
        <div class="{{ $lead && $rest->isNotEmpty() ? 'pb-talk' : '' }}">
            @if ($lead)@include('forumwright::pages.talk-card', ['p' => $lead, 'place' => $place($lead), 'small' => false])@endif
            @if ($rest->isNotEmpty())
                <div class="pb-card pb-rows">
                    @foreach ($rest as $rowPost)
                        @php $rowPlace = $place($rowPost); @endphp
                        <a href="{{ $rowPost->url() }}" class="pb-row">
                            @if ($layout === 'list' && $rowPost->author)@include('forumwright::partials.avatar', ['user' => $rowPost->author, 'size' => 46])@endif
                            <span class="pb-row-in"><span class="pb-row-t">{{ $rowPost->title }}</span><span class="pb-row-m">@if ($rowPlace)<span class="pb-dot"><i style="background: {{ $rowPlace->color }}"></i>{{ $rowPlace->name }}</span>@endif<span>{{ __('forumwright::pages.by_when', ['name' => $rowPost->author->display_name ?? __('forumwright::members.deleted_member'), 'when' => $rowPost->created_at?->diffForHumans()]) }}</span></span></span>
                            <span class="pb-count">{{ $d->icon('chat', 18) }}<span class="sr-only">{{ __('forumwright::pages.replies') }}</span>{{ number_format($rowPost->replies_count) }}</span>
                        </a>
                    @endforeach
                </div>
            @endif
        </div>
    @endif
</div>
@endif
