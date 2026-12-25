<div>
    @if ($sent)
        <span class="fw-way-big"><x-fw::icon name="mail" :size="34" /></span>
        <h1>{{ __('forumwright::auth.look_in_inbox') }}</h1>
        <p class="fw-way-sub" role="status">{{ __('forumwright::auth.reset_sent') }}</p>
        <a href="{{ route('login') }}" class="fw-btn fw-btn-ghost mt-6 w-full">{{ __('forumwright::auth.back_to_sign_in') }}</a>
        <p class="fw-way-alt">{{ __('forumwright::auth.nothing_there') }} <button type="button" wire:click="again" class="fw-way-link">{{ __('forumwright::errors.again') }}</button></p>
    @else
        <h1>{{ __('forumwright::auth.forgot_title') }}</h1>
        <p class="fw-way-sub">{{ __('forumwright::auth.forgot_help') }}</p>
        <form wire:submit="send" novalidate>
            <label for="email" class="fw-label">{{ __('forumwright::auth.email') }}</label>
            <input id="email" type="email" wire:model="email" class="fw-input" autocomplete="email" maxlength="255" required autofocus @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
            @include('forumwright::partials.way-error', ['for' => 'email'])
            <button type="submit" class="fw-btn fw-btn-primary mt-5 w-full" wire:loading.attr="disabled">{{ __('forumwright::auth.send_link') }}</button>
        </form>
        <p class="fw-way-alt"><a href="{{ route('login') }}" class="fw-way-link">{{ __('forumwright::auth.back_to_sign_in') }}</a></p>
    @endif
</div>
