@php $followers = trans_choice('forumwright::embeds.followers', $member->followers_count, ['count' => number_format($member->followers_count)]); @endphp
@if ($small)
@include('forumwright::embeds.row', ['from' => '@'.$member->handle, 'title' => $member->display_name, 'more' => $member->bio ?: $followers, 'picture' => $member->avatarUrl(), 'letter' => $member->initials()])
@else
<a href="{{ $url }}" class="fw-embed"><span class="fw-embed-cover is-low">@if ($member->bannerUrl())<img src="{{ $member->bannerUrl() }}" alt="" loading="lazy" decoding="async">@endif</span><span class="fw-embed-text"><span class="fw-embed-face">@include('forumwright::partials.avatar', ['user' => $member, 'size' => 66])</span><span class="fw-embed-end"><span><span class="fw-embed-title" dir="auto">{{ $member->display_name }}</span><span class="fw-embed-from"><bdi dir="ltr">{{ '@'.$member->handle }}</bdi></span>@if ($member->bio)<span class="fw-embed-more" dir="auto">{{ $member->bio }}</span>@endif</span><span class="fw-embed-facts"><span>{{ $followers }}</span></span><span class="fw-embed-go is-quiet">{{ __('forumwright::embeds.see_profile') }}</span></span></span></a>
@endif
