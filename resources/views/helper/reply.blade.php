{{-- One post of the AI helper: $reply, with $helper from Helper\Shown. The rest of the discussion's data as in posts.partials.reply. --}}
@php
    $ai = $helper['rows'][$reply->id] ?? ['kind' => 'answer', 'sources' => [], 'said' => null, 'solved' => false, 'asker' => false, 'buttons' => false, 'again' => false];
    $aiName = ['helper' => $helper['name']];
@endphp
<div class="fwh-box">
    <p class="fwh-by">@include('forumwright::helper.avatar', ['user' => $reply->author ?? $helper['user'], 'size' => $isChild ? 38 : 44])<span class="fwh-names"><strong>{{ $reply->author?->display_name ?? $helper['name'] }}</strong> @include('forumwright::helper.badge') <a href="#r{{ $reply->id }}"><time datetime="{{ $reply->created_at?->toIso8601String() }}">{{ $reply->created_at?->diffForHumans() }}</time></a>@if ($reply->edited_at && ! $hidden) <span class="fwh-mu" title="{{ \Forumwright\Members\Zones::reader($reply->edited_at)->toDayDateTimeString() }}">· {{ __('forumwright::groups.edited') }}</span>@endif @if ($isBest)<span class="fwh-best">{{ __('forumwright::groups.best_answer') }}</span>@endif</span></p>
    @if ($hidden)
        <p class="mt-2 italic text-fw-muted">{{ $reply->hidden_reason === \Forumwright\Helper\Helper::FOLDED ? __('forumwright::helper.folded') : __('forumwright::groups.hidden_by_mod', ['reason' => $reply->hidden_reason]) }}</p>
        @if ($canModerate && $reply->body !== '')<div class="fw-prose mt-1 rounded-lg border border-dashed border-fw-line p-2 text-sm text-fw-muted">{{ \Forumwright\Helper\Shown::body($reply->body, $reply->id, [], true) }}</div>@endif
    @elseif (request('edit') === 'r'.$reply->id && $viewer && $canModerate)
        @include('forumwright::posts.partials.edit-form', ['reply' => $reply])
    @else
        <div class="fw-prose fwh-body" data-fw-words="reply-{{ $reply->id }}">{{ \Forumwright\Helper\Shown::body($reply->body, $reply->id, $ai['sources']) }}</div>
        @include('forumwright::helper.sources', ['sources' => $ai['sources'], 'for' => $reply->id])
        @if ($ai['buttons'] && $ai['said'] === null)
            <form method="POST" action="{{ $post->actUrl() }}" class="fwh-fb" role="group" aria-label="{{ __('forumwright::helper.did_it_help') }}">
                @csrf<input type="hidden" name="do" value="ai-said"><input type="hidden" name="reply" value="{{ $reply->id }}">
                <button name="said" value="helped">@include('forumwright::helper.icon', ['name' => 'thumb', 'size' => 17]){{ __('forumwright::helper.helped') }}</button>
                <button name="said" value="not">@include('forumwright::helper.icon', ['name' => 'no', 'size' => 16]){{ __('forumwright::helper.not') }}</button>
                @if ($ai['asker'])<button name="said" value="person">@include('forumwright::helper.icon', ['name' => 'hand', 'size' => 18]){{ __('forumwright::helper.ask_person') }}</button>@endif
            </form>
        @elseif ($ai['said'] !== null)
            <p class="fwh-said {{ $ai['said'] === 'helped' ? 'is-ok' : '' }}" role="status">@include('forumwright::helper.icon', ['name' => ['helped' => 'check', 'person' => 'hand'][$ai['said']] ?? ($ai['asker'] && $ai['again'] ? 'search' : 'check'), 'size' => 19])<span>{{ match (true) {
                $ai['said'] === 'helped' && $ai['asker'] && $ai['solved'] => __('forumwright::helper.said_best'),
                $ai['said'] === 'person' && $ai['asker'] => __('forumwright::helper.said_person', $aiName),
                $ai['said'] === 'not' && $ai['asker'] && $ai['again'] => __('forumwright::helper.said_again', $aiName),
                default => __('forumwright::helper.said_thanks'),
            } }}</span></p>
        @endif
    @endif
    @include('forumwright::posts.partials.reply-actions')
</div>
@include('forumwright::posts.partials.reply-children')
