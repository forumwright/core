{{-- One list, two places: the page ($page) and the bell's drop-down. notifications.js keeps the numbers right after a press. --}}
@php
    $h = $page ? 'h1' : 'h2';
    $check = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.500l4.500 4.500L19 7.500"/></svg>';
    $bin = fn (int $size) => '<svg width="'.$size.'" height="'.$size.'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16M9 7V4.500h6V7M6.500 7l1 13h9l1-13M10 11v5.500M14 11v5.500"/></svg>';
    $ask = $ask ?? false;
@endphp
<div class="fw-nt {{ $page ? 'fw-nt-page' : 'fw-nt-drop' }}" data-fw-notes data-unread="{{ $unread }}" data-total="{{ $total }}"
     data-gone="{{ __('forumwright::notifications.deleted') }}" data-undo="{{ __('forumwright::notifications.undo') }}" data-failed="{{ __('forumwright::notifications.failed') }}"
     data-ask-one="{{ trans_choice('forumwright::notifications.delete_all_ask', 1, ['count' => '{n}']) }}" data-ask-other="{{ trans_choice('forumwright::notifications.delete_all_ask', 2, ['count' => '{n}']) }}">
    <form id="fw-nt-form" method="post" action="{{ route('forumwright.notifications.read') }}">@if (empty($abroad))@csrf @endif<input type="hidden" name="at" value="{{ now()->getTimestamp() }}"></form>
    <div class="fw-nt-head">
        <{{ $h }} class="fw-nt-title">{{ __('forumwright::notifications.title') }}</{{ $h }}>
        <span class="fw-nt-chip" data-new @if ($unread === 0) hidden @endif aria-label="{{ __('forumwright::notifications.new_count', ['count' => $unread]) }}" data-text="{{ __('forumwright::notifications.new_count', ['count' => '{n}']) }}" role="img"><span class="fw-nt-short" aria-hidden="true">{{ $unread }}</span><span class="fw-nt-long" aria-hidden="true">{{ __('forumwright::notifications.new_count', ['count' => $unread]) }}</span></span>
        <span class="fw-nt-gap"></span>
        @unless ($page)<button form="fw-nt-form" formaction="{{ route('forumwright.notifications.read') }}" class="fw-nt-icon fw-nt-all" data-do="read-all" data-new @if ($unread === 0) hidden @endif title="{{ __('forumwright::notifications.mark_all') }}" aria-label="{{ __('forumwright::notifications.mark_all') }}">{!! $check !!}</button>@endunless
        <a href="{{ route('forumwright.settings.notifications') }}" class="fw-nt-icon" title="{{ __('forumwright::notifications.settings_link') }}" aria-label="{{ __('forumwright::notifications.settings_link') }}"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 7h9M18 7h2M4 17h2M11 17h9"/><circle cx="15.5" cy="7" r="2.500"/><circle cx="8.500" cy="17" r="2.500"/></svg></a>
        @unless ($page)<button type="button" class="fw-nt-icon fw-nt-x" data-do="close" title="{{ __('forumwright::ui.close') }}" aria-label="{{ __('forumwright::ui.close') }}"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.200" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button>@endunless
    </div>
    @if ($page)
        <div class="fw-nt-bar" data-any @if ($total === 0) hidden @endif>
            <button form="fw-nt-form" formaction="{{ route('forumwright.notifications.read') }}" class="fw-nt-link fw-nt-all-named" data-do="read-all" data-new @if ($unread === 0) hidden @endif><span>{!! $check !!}</span>{{ __('forumwright::notifications.mark_all') }}</button>
            <a href="{{ route('forumwright.notifications', ['clear' => 1]) }}" class="fw-nt-link fw-nt-quiet" data-do="ask">{!! $bin(17) !!}{{ __('forumwright::notifications.delete_all') }}</a>
        </div>
        @if (session('notification_deleted'))
            <p class="fw-status fw-nt-undone" role="status">{{ __('forumwright::notifications.deleted') }} <button form="fw-nt-form" formaction="{{ route('forumwright.notifications.undo', (int) session('notification_deleted')) }}" class="fw-nt-link">{{ __('forumwright::notifications.undo') }}</button></p>
        @endif
    @endif
    {{-- closedby: without it Android's Back does nothing at all while this is open inside the drop-down. --}}
    <dialog class="fw-nt-ask" closedby="closerequest" aria-labelledby="fw-nt-q" aria-describedby="fw-nt-q-help" @if ($ask && $total > 0) open @endif>
        <div>
            <span class="fw-nt-bin">{!! $bin(28) !!}</span>
            <p class="fw-nt-q" id="fw-nt-q">{{ trans_choice('forumwright::notifications.delete_all_ask', $total, ['count' => $total]) }}</p>
            <p id="fw-nt-q-help">{{ __('forumwright::notifications.delete_all_help') }}</p>
            <div class="fw-nt-two">
                <a href="{{ route('forumwright.notifications') }}" class="fw-nt-btn" data-do="keep" role="button">{{ __('forumwright::notifications.keep') }}</a>
                <button form="fw-nt-form" formaction="{{ route('forumwright.notifications.clear') }}" name="_method" value="DELETE" class="fw-nt-btn is-danger" data-do="delete-all">{{ __('forumwright::notifications.delete_all') }}</button>
            </div>
        </div>
    </dialog>
    <div class="fw-nt-list" data-list>
        <p class="fw-nt-done" data-done @if ($unread > 0 || $total === 0) hidden @endif><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.200" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.500l4.500 4.500L19 7.500"/></svg>{{ __('forumwright::notifications.caught_up') }}</p>
        @include('forumwright::notifications.rows', ['h' => $page ? 'h2' : 'h3'])
        <div class="fw-nt-none" data-none @if ($total > 0) hidden @endif>
            <span class="fw-nt-halo"><svg width="42" height="42" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.800" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 8a6 6 0 1 1 12 0c0 7 3 9 3 9H3s3-2 3-9M10 21h4"/></svg></span>
            <p class="fw-nt-none-title">{{ __('forumwright::notifications.none') }}</p>
            <p>{{ __('forumwright::notifications.none_help') }}</p>
        </div>
    </div>
    @unless ($page)
        <div class="fw-nt-foot">
            <a href="{{ route('forumwright.notifications') }}" class="fw-nt-link">{{ __('forumwright::notifications.see_all') }}</a>
            <a href="{{ route('forumwright.notifications', ['clear' => 1]) }}" class="fw-nt-link fw-nt-quiet" data-do="ask" data-any @if ($total === 0) hidden @endif>{!! $bin(17) !!}{{ __('forumwright::notifications.delete_all') }}</a>
        </div>
    @endunless
</div>
