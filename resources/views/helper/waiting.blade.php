{{-- Answers that wait for staff. "Edit" is a link, so it works without JavaScript too. --}}
@foreach ($helper['waiting'] as $rowWait)
    @php $waitLook = $rowWait['look']; $waitId = 'w'.$waitLook->id; $waitEdit = request('edit') === $waitId; @endphp
    <section class="fwh-wait" id="{{ $waitId }}" aria-labelledby="{{ $waitId }}-h">
        <div class="fwh-wait-top">@include('forumwright::helper.icon', ['name' => 'clock', 'size' => 22])<div><h2 id="{{ $waitId }}-h">{{ __('forumwright::helper.waiting') }}</h2><p>{{ __('forumwright::helper.waiting_'.($rowWait['row']['kind'] === 'ask' ? 'ask' : 'text'), ['helper' => $helper['name']]) }}</p></div></div>
        <form method="POST" data-fw-posts action="{{ $post->actUrl() }}">
            @csrf<input type="hidden" name="look" value="{{ $waitLook->id }}">
            <div class="fwh-box">
                <p class="fwh-by">@include('forumwright::helper.avatar', ['user' => $helper['user'], 'size' => 44])<span class="fwh-names"><strong>{{ $helper['name'] }}</strong> @include('forumwright::helper.badge') <span class="fwh-mu">{{ $waitLook->created_at?->diffForHumans() }}</span></span></p>
                @if ($waitEdit)
                    <div class="mt-3"><label for="fwh-{{ $waitId }}" class="sr-only">{{ __('forumwright::helper.edit') }}</label>
                    @include('forumwright::partials.editor-open')
                    <textarea id="fwh-{{ $waitId }}" @include('forumwright::partials.editor-attrs') data-fw-editor-open name="body" rows="8" maxlength="{{ \Forumwright\Groups\Posting::MAX_BODY }}" required class="fw-input">{{ $waitLook->answer['html'] }}</textarea>
                    @include('forumwright::partials.editor-close', ['for' => 'fwh-'.$waitId])</div>
                @else
                    <div class="fw-prose fwh-body">{{ \Forumwright\Helper\Shown::body($waitLook->answer['html'], -$waitLook->id, $rowWait['row']['sources']) }}</div>
                @endif
                @include('forumwright::helper.sources', ['sources' => $rowWait['row']['sources'], 'for' => -$waitLook->id])
            </div>
            <div class="fwh-wait-do">
                <button name="do" value="ai-post" class="fw-btn fw-btn-primary">@include('forumwright::helper.icon', ['name' => 'check', 'size' => 18]){{ __('forumwright::helper.'.($waitEdit ? 'save_post' : 'post')) }}</button>
                @if ($waitEdit)<a href="{{ $post->url() }}#{{ $waitId }}" class="fw-btn fw-btn-ghost">{{ __('forumwright::groups.cancel') }}</a>
                @else<a href="{{ $post->url() }}?edit={{ $waitId }}#{{ $waitId }}" class="fw-btn fw-btn-ghost">@include('forumwright::helper.icon', ['name' => 'pen', 'size' => 17]){{ __('forumwright::helper.edit') }}</a>
                <button name="do" value="ai-discard" class="fw-btn fw-btn-ghost">@include('forumwright::helper.icon', ['name' => 'trash', 'size' => 17]){{ __('forumwright::helper.discard') }}</button>@endif
            </div>
        </form>
    </section>
@endforeach
