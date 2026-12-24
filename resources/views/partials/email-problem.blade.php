{{-- Our emails to this member come back: ask for an address that works, on every page, until there is one. --}}
<div class="mx-auto max-w-[75rem] px-4 py-4 sm:px-6">
<div class="fw-mail-note flex flex-wrap items-center gap-x-4 gap-y-3 rounded-2xl p-4" role="note">
    <span class="fw-mail-note-i" aria-hidden="true"><svg viewBox="0 0 24 24" width="23" height="23" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2.5"/><path d="m4 7.5 8 5.5 8-5.5"/></svg></span>
    <p class="min-w-0 flex-1 basis-60" style="overflow-wrap:anywhere"><strong>{{ __('forumwright::members.email_banner_title', ['email' => $viewer->email]) }}</strong><br>{{ __('forumwright::members.email_banner_text') }}</p>
    <a href="{{ route('forumwright.settings.email') }}" class="fw-btn fw-btn-primary">{{ __('forumwright::members.email_banner_button') }}</a>
</div>
</div>
