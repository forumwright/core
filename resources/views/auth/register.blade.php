<div>
    @if (! $open)
        <span class="fw-way-big"><x-fw::icon name="lock" :size="34" /></span>
        <h1>{{ __('forumwright::auth.registration_closed_title') }}</h1>
        <p class="fw-way-sub">{{ __('forumwright::auth.registration_closed_help') }}</p>
        <a href="{{ route('login') }}" class="fw-btn fw-btn-primary mt-6 w-full">{{ __('forumwright::auth.sign_in') }}</a>
    @else
        @php $two = count($asks) > 1; @endphp
        @if ($asks !== [])
            @include('forumwright::joining.ask-styles')
        @endif
        @if ($two)
            @if ($step === 2)<button type="button" class="fw-way-link fw-ask-back" onclick="history.back()"><x-fw::icon name="chevron-left" :size="17" />{{ __('forumwright::joining.back') }}</button>@endif
            @include('forumwright::joining.steps', ['at' => $step, 'n' => count($asks)])
        @endif
        <h1 @if ($two) tabindex="-1" id="fw-join-title" @endif>{{ $step === 2 ? trans_choice('forumwright::joining.title', count($asks)) : __('forumwright::auth.join_title') }}</h1>
        <p class="fw-way-sub">{{ $step === 2 ? __('forumwright::joining.from', ['site' => app(\Forumwright\View\Beside::class)->name()]) : __($approval ? 'forumwright::auth.join_approval' : 'forumwright::auth.join_help') }}</p>
        <form wire:submit="register" novalidate>
            @if ($two)<div @if ($step === 2) hidden @endif>@endif
            <label for="display_name" class="fw-label">{{ __('forumwright::members.display_name') }}</label>
            <input id="display_name" type="text" wire:model="display_name" class="fw-input" autocomplete="name" maxlength="80" required autofocus @error('display_name') aria-invalid="true" aria-describedby="display_name-error" @enderror>
            @include('forumwright::partials.way-error', ['for' => 'display_name'])

            <label for="handle" class="fw-label">{{ __('forumwright::members.handle') }}</label>
            <span class="fw-at" dir="ltr"><span aria-hidden="true">@</span><input id="handle" type="text" wire:model="handle" class="fw-input" autocomplete="username" autocapitalize="none" spellcheck="false" maxlength="30" aria-describedby="handle-help" required @error('handle') aria-invalid="true" @enderror></span>
            <div id="handle-help">
                @include('forumwright::partials.way-error', ['for' => 'handle'])
                @if ($free !== [])<p class="fw-help">{{ __('forumwright::auth.handles_free') }} @foreach ($free as $one)<button type="button" class="fw-way-link" wire:click="$set('handle', '{{ $one }}')" dir="ltr">{{ '@'.$one }}</button> @endforeach</p>
                @else<p class="fw-help">{{ __('forumwright::members.handle_help') }}</p>@endif
            </div>

            <label for="email" class="fw-label">{{ __('forumwright::auth.email') }}</label>
            <input id="email" type="email" wire:model="email" class="fw-input" autocomplete="email" maxlength="255" aria-describedby="email-help" required @error('email') aria-invalid="true" @enderror>
            <div id="email-help">
                @include('forumwright::partials.way-error', ['for' => 'email'])
                <p class="fw-help">{{ __('forumwright::auth.email_help') }}</p>
            </div>

            @include('forumwright::partials.password-field', ['id' => 'password', 'label' => __('forumwright::auth.password'), 'complete' => 'new-password', 'least' => 10])
            @if ($two)</div>@endif
            @if ($step === 2 || count($asks) === 1)
                @foreach ($asks as $q)
                    @include('forumwright::joining.question', ['q' => $q])
                @endforeach
                <p class="fw-ask-who"><x-fw::icon name="lock" :size="17" /><span>{{ trans_choice('forumwright::joining.only_team', count($asks)) }}</span></p>
            @endif

            <div class="fw-hp" aria-hidden="true">
                <label for="website">Website</label>
                <input id="website" type="text" wire:model="website" tabindex="-1" autocomplete="off">
            </div>
            <button type="submit" class="fw-btn fw-btn-primary mt-5 w-full" wire:loading.attr="disabled">@if ($two && $step === 1){{ __('forumwright::joining.next') }}<x-fw::icon name="arrow-right" :size="18" />@else{{ __('forumwright::auth.create_account') }}@endif</button>
        </form>
        @if ($two)
            @script
            <script>
                // The second step is a place to go back from: a phone's own Back leads to the first one, with everything still there.
                const title = () => { const h = document.getElementById('fw-join-title'); h?.scrollIntoView({ block: 'center' }); h?.focus({ preventScroll: true }); };
                const there = (e) => { e?.focus(); e?.scrollIntoView({ block: 'center' }); }; // Safari on a phone doesn't scroll to it by itself
                $wire.on('fw-join-step', ({ step }) => {
                    if (step === 2) { if (history.state?.fwJoin !== 2) history.pushState({ fwJoin: 2 }, ''); }
                    else if (history.state?.fwJoin === 2) history.back(); // the server went back, for a field in the first step
                    setTimeout(() => { const wrong = document.querySelector('.fw-way-in [aria-invalid=true]:not([hidden] *)'); wrong ? there(wrong) : title(); }, 60);
                });
                $wire.on('fw-join-wrong', () => setTimeout(() => there(document.querySelector('.fw-way-in [data-fw-wrong]')), 60));
                addEventListener('popstate', (e) => {
                    const asked = e.state?.fwJoin === 2;
                    if ($wire.step === 2 && ! asked) $wire.back();
                    if ($wire.step === 1 && asked) $wire.register(); // the browser's Forward is our Next
                });
            </script>
            @endscript
        @endif
        <p class="fw-way-alt"@if ($step === 2) hidden @endif>{{ __('forumwright::auth.have_one') }} <a href="{{ route('login') }}" class="fw-way-link">{{ __('forumwright::auth.sign_in') }}</a></p>
    @endif
</div>
