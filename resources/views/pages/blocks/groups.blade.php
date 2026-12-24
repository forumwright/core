@if ($groups->isNotEmpty() || $d->editing)
<div class="pb-w">
    @include('forumwright::pages.head', ['more' => $c['all'] ? route('forumwright.groups') : null, 'words' => trans_choice('forumwright::pages.all_groups', $total, ['count' => number_format($total)])])
    @if ($groups->isEmpty())<p class="pb-card pb-none">{{ __('forumwright::pages.none_groups') }}</p>@endif
    <div class="pb-gs is-{{ $layout }}" style="--n: {{ min(4, max(2, $groups->count())) }}">
        @foreach ($groups as $rowGroup)
            <a href="{{ $rowGroup->url() }}" class="pb-card pb-gc">
                @include('forumwright::groups.partials.cover', ['group' => $rowGroup, 'class' => 'pb-gc-pic', 'slot' => ''])
                <span class="pb-gc-in"><span class="pb-gc-t">{{ $rowGroup->name }}</span>@if ($rowGroup->tagline)<span class="pb-mu">{{ $rowGroup->tagline }}</span>@endif<span class="pb-by">@include('forumwright::pages.faces', ['people' => $faces[$rowGroup->id] ?? [], 'size' => 28]){{ trans_choice('forumwright::pages.members', $rowGroup->members_count, ['count' => number_format($rowGroup->members_count)]) }}</span></span>
            </a>
        @endforeach
    </div>
</div>
@endif
