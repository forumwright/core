<div class="mx-auto max-w-3xl">
    @include('forumwright::settings.nav')
    <div class="mb-4">
        <h1 class="text-2xl font-extrabold text-fw-text">{{ __('forumwright::notifications.settings_title') }}</h1>
        <p class="mt-1 text-fw-muted">{{ __('forumwright::notifications.settings_help') }}</p>
    </div>

    @if (auth()->user()?->email_problem === 'spam')
        <div class="mb-5 flex flex-wrap items-center gap-x-4 gap-y-3 rounded-2xl p-4 fw-mail-note" role="note">
            <p class="min-w-0 flex-1 basis-60">{{ __('forumwright::members.email_spam_note') }}</p>
            <form method="POST" action="{{ route('forumwright.settings.email.again') }}">@csrf<button type="submit" class="fw-btn fw-btn-primary">{{ __('forumwright::members.email_spam_again') }}</button></form>
        </div>
    @endif

    @php $cols = $push ? ['site', 'email', 'push'] : ['site', 'email']; $grid = $push ? 'grid-cols-[minmax(0,1fr)_4rem_4rem_4rem] sm:grid-cols-[minmax(0,1fr)_6.5rem_6.5rem_6.5rem]' : 'grid-cols-[minmax(0,1fr)_5.5rem_5.5rem] sm:grid-cols-[minmax(0,1fr)_7rem_7rem]'; @endphp
    <x-forumwright::slot name="settings.notifications.top" />

    <section class="fw-card overflow-hidden p-0" aria-labelledby="n-types">
        <h2 id="n-types" class="sr-only">{{ __('forumwright::notifications.col_type') }}</h2>
        <div class="grid {{ $grid }} items-center gap-x-2 border-b border-fw-line bg-fw-bg px-5 py-3 text-xs font-bold uppercase tracking-[.08em] text-fw-muted" aria-hidden="true">
            <span>{{ __('forumwright::notifications.col_type') }}</span><span class="text-center">{{ __('forumwright::notifications.col_site') }}</span><span class="text-center">{{ __('forumwright::notifications.col_email') }}</span>@if ($push)<span class="text-center">{{ __('forumwright::notifications.col_push') }}</span>@endif
        </div>
        <ul class="divide-y divide-fw-line">
            @foreach ($types as $type => $row)
                <li class="grid {{ $grid }} items-center gap-x-2 px-5 py-4" wire:key="t-{{ $type }}">
                    <div class="min-w-0">
                        <p class="font-semibold text-fw-text">{{ $row['label'] }}</p>
                        @if ($row['help'] !== '')<p class="text-sm text-fw-muted">{{ $row['help'] }}</p>@endif
                        @if ($row['soon'])<p class="text-xs text-fw-muted">{{ __('forumwright::notifications.type_soon') }}</p>@endif
                    </div>
                    @foreach ($cols as $col)
                        <label class="fw-switch justify-self-center">
                            <input type="checkbox" role="switch" wire:model.live="prefs.{{ $type }}.{{ $col }}" @disabled($col === 'email' && $timing === 'off')
                                   aria-label="{{ $row['label'] }}: {{ __('forumwright::notifications.col_'.$col) }}">
                            <span aria-hidden="true"></span>
                        </label>
                    @endforeach
                </li>
            @endforeach
        </ul>
    </section>

    <section class="fw-card mt-5 p-5 sm:p-6" aria-labelledby="n-timing">
        <h2 id="n-timing" class="text-lg font-bold text-fw-text">{{ __('forumwright::notifications.timing_title') }}</h2>
        <div class="mt-3 grid gap-2.5 sm:grid-cols-2" role="radiogroup" aria-labelledby="n-timing">
            @foreach ($timings as $t)
                <label class="flex cursor-pointer gap-3 rounded-2xl border border-fw-line p-4 has-[:checked]:border-fw-accent has-[:checked]:bg-fw-accent-soft">
                    <input type="radio" wire:model.live="timing" value="{{ $t }}" class="mt-1 size-4 accent-[var(--fw-accent)]">
                    <span><span class="block font-semibold text-fw-text">{{ __('forumwright::notifications.digest_'.$t) }}</span><span class="block text-sm text-fw-muted">{{ __('forumwright::notifications.timing_'.$t.'_help') }}</span></span>
                </label>
            @endforeach
        </div>
        <p class="mt-3 text-sm text-fw-muted">{{ __('forumwright::notifications.timing_note') }}</p>
        @if ($accepted)<p class="mt-1 text-sm"><a href="{{ route('forumwright.replies.waiting') }}" class="inline-flex min-h-11 items-center font-semibold text-fw-accent underline">{{ __('forumwright::inbound.accepted_title') }}</a></p>@endif
    </section>

    <livewire:forumwright.time-zone />

    <p class="mt-3 h-5 text-sm font-semibold text-fw-ok" role="status" aria-live="polite">@if ($saved){{ __('forumwright::notifications.saved') }}@endif</p>
</div>
