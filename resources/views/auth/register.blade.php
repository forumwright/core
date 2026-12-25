<div>
    @if (! $open)
        <span class="fw-way-big"><x-fw::icon name="lock" :size="34" /></span>
        <h1>{{ __('forumwright::auth.registration_closed_title') }}</h1>
        <p class="fw-way-sub">{{ __('forumwright::auth.registration_closed_help') }}</p>
        <a href="{{ route('login') }}" class="fw-btn fw-btn-primary mt-6 w-full">{{ __('forumwright::auth.sign_in') }}</a>
    @else
        <h1>{{ __('forumwright::auth.join_title') }}</h1>
        <p class="fw-way-sub">{{ __($approval ? 'forumwright::auth.join_approval' : 'forumwright::auth.join_help') }}</p>
        <form wire:submit="register" novalidate>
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

            <div class="fw-hp" aria-hidden="true">
                <label for="website">Website</label>
                <input id="website" type="text" wire:model="website" tabindex="-1" autocomplete="off">
            </div>
            <button type="submit" class="fw-btn fw-btn-primary mt-5 w-full" wire:loading.attr="disabled">{{ __('forumwright::auth.create_account') }}</button>
        </form>
        <p class="fw-way-alt">{{ __('forumwright::auth.have_one') }} <a href="{{ route('login') }}" class="fw-way-link">{{ __('forumwright::auth.sign_in') }}</a></p>
    @endif
</div>
