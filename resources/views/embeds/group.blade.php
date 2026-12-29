@php
    $members = trans_choice('forumwright::groups.members', $group->members_count, ['count' => number_format($group->members_count)]);
    $kind = __('forumwright::embeds.'.($group->isPrivate() ? 'private_group' : 'group'));
@endphp
@if ($small)
@include('forumwright::embeds.row', ['from' => $kind, 'title' => $group->name, 'more' => $group->tagline ?: $members, 'picture' => $group->bannerUrl(), 'wide' => true, 'letter' => $group->letter(), 'color' => $group->color])
@else
<a href="{{ $url }}" class="fw-embed"><span class="fw-embed-cover" style="--k: {{ $group->color }}">@if ($group->bannerUrl())<img src="{{ $group->bannerUrl() }}" alt="" loading="lazy" decoding="async" style="object-position: 50% {{ $group->banner_focus }}%">@endif</span><span class="fw-embed-text"><span class="fw-embed-letter" style="--k: {{ $group->color }}" aria-hidden="true">{{ $group->letter() }}</span><span class="fw-embed-end"><span><span class="fw-embed-from">{{ $kind }}</span><span class="fw-embed-title" dir="auto">{{ $group->name }}</span>@if ($group->tagline)<span class="fw-embed-more" dir="auto">{{ $group->tagline }}</span>@endif</span><span class="fw-embed-facts">@include('forumwright::embeds.faces')<span>{{ $members }}</span><span>{{ trans_choice('forumwright::embeds.week', $week, ['count' => number_format($week)]) }}</span></span><span class="fw-embed-go">{{ __('forumwright::embeds.see_group') }}</span></span></span></a>
@endif
