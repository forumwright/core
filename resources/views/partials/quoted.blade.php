{{-- The words someone is asking about, when the form comes back with a mistake in it (words.js puts them there first). --}}
@if (is_string(old('quote')) && old('quote') !== '')
    <div class="fw-quoted"><span>“{{ old('quote') }}”</span><button type="button" aria-label="{{ __('forumwright::words.unquote') }}"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button><input type="hidden" name="quote" value="{{ old('quote') }}"></div>
@endif
