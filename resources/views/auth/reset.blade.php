<div>
    @if ($late)
        <span class="fw-way-big"><x-fw::icon name="clock" :size="34" /></span>
        <h1>{{ __('forumwright::auth.link_late') }}</h1>
        <p class="fw-way-sub">{{ __('forumwright::auth.link_late_help') }}</p>
        <a href="{{ route('password.request') }}" class="fw-btn fw-btn-primary mt-6 w-full">{{ __('forumwright::auth.link_new') }}</a>
    @else
        <h1>{{ __('forumwright::auth.reset_title') }}</h1>
        <p class="fw-way-sub">{!! __('forumwright::auth.reset_for', ['email' => '<b><bdi>'.e($email).'</bdi></b>']) !!}</p>
        <form wire:submit="resetPassword" novalidate>
            {{-- Not shown, but there: password managers save the new one under this address. --}}
            <input type="email" value="{{ $email }}" autocomplete="username" class="fw-hp" tabindex="-1" aria-hidden="true" readonly>
            @include('forumwright::partials.password-field', ['id' => 'password', 'label' => __('forumwright::auth.new_password'), 'complete' => 'new-password', 'least' => 10, 'focus' => true])
            <button type="submit" class="fw-btn fw-btn-primary mt-5 w-full" wire:loading.attr="disabled">{{ __('forumwright::auth.save_password') }}</button>
        </form>
    @endif
</div>
