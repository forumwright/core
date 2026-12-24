{{-- One picture in the row (partials/pictures-new, posts/partials/edit-pictures): $key, $src, $n (its place) and $total; $gone in the
     edit form, $photo (its place in $photos) in a composer. resources/js/pictures.js moves it, and copies one for a new upload. --}}
@php $say = fn (string $what) => str_replace(['{n}', '{total}'], [$n, $total], __('forumwright::groups.pictures.'.$what)); @endphp
<li class="fw-pic"{{ ($gone ?? false) ? ' data-gone' : '' }} data-fw-pic="{{ $key }}" @isset($photo) wire:key="pic-{{ $key }}" @endisset>
    <span class="fw-pic-face" @isset($photo) data-fw-photo-thumb="{{ $photo }}" data-name="{{ $name }}" @endisset>
        <img @if ($src) src="{{ $src }}" @endif alt="{{ $say('one') }}" draggable="false" decoding="async">
        <span class="fw-pic-mark">{{ __('forumwright::groups.pictures.on_card') }}</span>
        <span class="fw-pic-gone">{{ __('forumwright::groups.pictures.gone') }}</span>
    </span>
    <span class="fw-pic-tools">
        <button type="button" data-fw-pic-do="earlier" aria-label="{{ $say('earlier') }}" @if ($n === 1) aria-disabled="true" @endif><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="rtl:-scale-x-100"><path d="M19 12H5m6-6-6 6 6 6"/></svg></button>
        <button type="button" data-fw-pic-do="later" aria-label="{{ $say('later') }}" @if ($n === $total) aria-disabled="true" @endif><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="rtl:-scale-x-100"><path d="M5 12h14m-6-6 6 6-6 6"/></svg></button>
        <button type="button" data-fw-pic-do="remove" aria-label="{{ $say('remove') }}"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 12a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2l1-12M9 7V5a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/></svg></button>
        @unless (isset($photo))<button type="button" data-fw-pic-do="undo" aria-label="{{ __('forumwright::groups.pictures.undo_one') }}">{{ __('forumwright::groups.pictures.undo') }}</button>@endunless
    </span>
    @unless (isset($photo))
        <input type="hidden" name="order[]" value="{{ $key }}">
        @if ($src)
            <noscript>
                <span class="fw-pic-plain">
                    <label><input type="radio" name="first" value="{{ $key }}"> {{ __('forumwright::groups.pictures.first_word') }}</label>
                    <label><input type="checkbox" name="remove[]" value="{{ $key }}" @checked($gone ?? false)> {{ __('forumwright::groups.pictures.remove_word') }}</label>
                </span>
            </noscript>
        @endif
    @endunless
</li>
