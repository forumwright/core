{{-- Actions on a post or reply: plain POST forms, so they work without JavaScript. --}}
@php $act = $post->actUrl(); $isReply = isset($reply); $subject = $isReply ? $reply : $post; @endphp
<details class="relative" x-data x-on:click.outside="$el.removeAttribute('open')">
    <summary class="list-none cursor-pointer rounded-full px-1 py-1 text-sm font-semibold text-fw-muted hover:bg-fw-bg hover:text-fw-text" aria-label="{{ __('forumwright::members.more') }}"><x-fw::icon name="more" :size="20" class="inline-block align-middle" /></summary>
    <div class="fw-card absolute end-0 z-30 mt-1 flex w-60 flex-col p-1.5 shadow-xl">
        @if ($canModerate)
            @if (! $isReply)
                <form method="POST" action="{{ $act }}">@csrf<input type="hidden" name="do" value="{{ $post->pinned_at ? 'unpin' : 'pin' }}"><button class="w-full rounded-lg px-3 py-2 text-start font-semibold text-fw-text hover:bg-fw-bg">{{ $post->pinned_at ? __('forumwright::groups.unpin') : __('forumwright::groups.pin') }}</button></form>
                <form method="POST" action="{{ $act }}">@csrf<input type="hidden" name="do" value="{{ $post->locked_at ? 'unlock' : 'lock' }}"><button class="w-full rounded-lg px-3 py-2 text-start font-semibold text-fw-text hover:bg-fw-bg">{{ $post->locked_at ? __('forumwright::groups.unlock') : __('forumwright::groups.lock') }}</button></form>
            @endif
            @if ($subject->hidden_at && $subject->hidden_reason !== 'deleted by author')
                <form method="POST" action="{{ $act }}">@csrf<input type="hidden" name="do" value="unhide">@if ($isReply)<input type="hidden" name="reply" value="{{ $reply->id }}">@endif<button class="w-full rounded-lg px-3 py-2 text-start font-semibold text-fw-text hover:bg-fw-bg">{{ __('forumwright::groups.unhide') }}</button></form>
            @elseif (! $subject->hidden_at)
                <form method="POST" action="{{ $act }}" class="border-t border-fw-line p-2">@csrf<input type="hidden" name="do" value="hide">@if ($isReply)<input type="hidden" name="reply" value="{{ $reply->id }}">@endif
                    <label class="block text-xs font-semibold text-fw-muted" for="why-{{ $isReply ? 'r'.$reply->id : 'p' }}">{{ __('forumwright::groups.hide_why') }}</label>
                    <input id="why-{{ $isReply ? 'r'.$reply->id : 'p' }}" name="reason" maxlength="255" class="fw-input mt-1 !py-1.5 text-sm">
                    <button class="fw-btn fw-btn-ghost mt-2 !min-h-9 w-full !text-fw-danger">{{ __('forumwright::groups.hide') }}</button>
                </form>
            @endif
        @endif
        @if ($viewer && (($canEditOwn && $subject->user_id === $viewer->id && ! $subject->hidden_at && ! $post->locked_at) || $canModerate) && $subject->hidden_reason !== 'deleted by author')
            <a href="{{ $post->url() }}?edit={{ $isReply ? 'r'.$reply->id : 'p' }}#{{ $isReply ? 'r'.$reply->id : 'post' }}" class="w-full rounded-lg px-3 py-2 text-start font-semibold text-fw-text no-underline hover:bg-fw-bg">{{ __('forumwright::groups.edit') }}</a>
        @endif
        @if ($canModerate && ! $subject->hidden_at && $viewer?->can('moderate.posts'))
            @php $rowSites = app(\Forumwright\Embeds\Embeds::class)->sites($subject); $rowId = 'never-'.($isReply ? 'r'.$reply->id : 'p'); @endphp
            @if ($rowSites !== [])
                <form method="POST" action="{{ route('forumwright.embeds.never') }}" data-fw-confirm="{{ __('forumwright::embeds.never_confirm') }}" data-fw-confirm-ok="{{ __('forumwright::embeds.never_ok') }}">@csrf
                    @if (count($rowSites) === 1)
                        <input type="hidden" name="site" value="{{ $rowSites[0] }}"><button class="w-full rounded-lg px-3 py-2 text-start font-semibold text-fw-text wrap-anywhere hover:bg-fw-bg">{{ __('forumwright::embeds.never', ['site' => $rowSites[0]]) }}</button>
                    @else
                        <label class="block px-3 pt-2 text-xs font-semibold text-fw-muted" for="{{ $rowId }}">{{ __('forumwright::embeds.never', ['site' => '…']) }}</label>
                        <span class="flex items-center gap-1.5 p-1.5"><select id="{{ $rowId }}" name="site" class="fw-input min-w-0 !py-1.5 text-sm">@foreach ($rowSites as $rowSite)<option>{{ $rowSite }}</option>@endforeach</select><button class="fw-btn fw-btn-quiet !min-h-9 shrink-0">{{ __('forumwright::embeds.never_do') }}</button></span>
                    @endif
                </form>
            @endif
        @endif
        <x-forumwright::slot name="thread.tools" :post="$post" :reply="$isReply ? $reply : null" :viewer="$viewer" :moderate="$canModerate" />
        {{-- Mute: the thread (on the post), or the person (on someone else's reply). --}}
        @if ($viewer && ! $isReply)
            @include('forumwright::partials.mute-button', ['kind' => 'thread', 'value' => $post->id, 'label' => __('forumwright::members.mute_thread')])
        @elseif ($viewer && $isReply && $reply->user_id && $reply->user_id !== $viewer->id && $reply->author)
            @include('forumwright::partials.mute-button', ['kind' => 'person', 'value' => $reply->user_id, 'label' => __('forumwright::members.mute_person', ['name' => $reply->author->display_name])])
        @endif
        @if ($canModerate)
            <form method="POST" action="{{ $act }}" data-fw-confirm="{{ $isReply ? __('forumwright::groups.purge_reply_confirm') : __('forumwright::groups.purge_post_confirm') }}" data-fw-confirm-ok="{{ __('forumwright::groups.purge') }}" data-fw-confirm-danger>@csrf<input type="hidden" name="do" value="purge">@if ($isReply)<input type="hidden" name="reply" value="{{ $reply->id }}">@endif<button class="w-full rounded-lg px-3 py-2 text-start font-semibold text-fw-danger hover:bg-fw-bg">{{ __('forumwright::groups.purge') }}</button></form>
        @endif
        @if ($viewer && $canEditOwn && $subject->user_id === $viewer->id && ! $subject->hidden_at)
            <form method="POST" action="{{ $act }}" data-fw-confirm="{{ __('forumwright::groups.'.($isReply ? 'delete_confirm' : 'delete_post_confirm')) }}" data-fw-confirm-ok="{{ __('forumwright::ui.do_delete') }}" data-fw-confirm-danger>@csrf<input type="hidden" name="do" value="delete">@if ($isReply)<input type="hidden" name="reply" value="{{ $reply->id }}">@endif<button class="w-full rounded-lg px-3 py-2 text-start font-semibold text-fw-danger hover:bg-fw-bg">{{ __('forumwright::groups.delete') }}</button></form>
        @elseif ($viewer && $canReport && $subject->user_id !== $viewer->id)
            <form method="POST" action="{{ $act }}" class="flex items-center gap-1.5 p-1.5">@csrf<input type="hidden" name="do" value="report">@if ($isReply)<input type="hidden" name="reply" value="{{ $reply->id }}">@endif
                <label class="sr-only" for="rr-{{ $isReply ? 'r'.$reply->id : 'p' }}">{{ __('forumwright::messages.report_why') }}</label>
                <select id="rr-{{ $isReply ? 'r'.$reply->id : 'p' }}" name="reason" class="fw-input !py-1.5 text-sm">@foreach (\Forumwright\Models\Report::REASONS as $r)<option value="{{ $r }}">{{ __('forumwright::messages.reason_'.$r) }}</option>@endforeach</select>
                <button class="fw-btn fw-btn-quiet !min-h-9 shrink-0">{{ __('forumwright::groups.report') }}</button>
            </form>
        @endif
    </div>
</details>
