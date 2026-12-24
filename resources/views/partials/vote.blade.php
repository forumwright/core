{{-- An upvote: a plain form, so it works without JavaScript; app.js makes it instant (and puts it back if it fails). --}}
@php $compact = $compact ?? false; @endphp
<form method="POST" action="{{ route('forumwright.vote', ['type' => $type, 'id' => $id]) }}" class="contents" data-fw-vote>
    @csrf
    <button type="submit" aria-pressed="{{ $voted ? 'true' : 'false' }}" aria-label="{{ $voted ? __('forumwright::groups.upvoted') : __('forumwright::groups.upvote') }}"
        data-on="{{ __('forumwright::groups.upvoted') }}" data-off="{{ __('forumwright::groups.upvote') }}"
        class="fw-vote {{ $compact ? 'inline-flex min-h-8 items-center gap-1 rounded-full px-2.5 text-sm font-bold' : 'flex w-11 flex-col items-center gap-0.5 rounded-xl py-1.5 font-bold' }}">
        <svg width="{{ $compact ? 14 : 18 }}" height="{{ $compact ? 14 : 18 }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 14l6-6 6 6"/></svg>
        <span class="{{ $compact ? '' : 'text-[15px]' }}" data-fw-score>{{ number_format($score) }}</span>
    </button>
</form>
