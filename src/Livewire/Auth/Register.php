<?php

namespace Forumwright\Livewire\Auth;

use Forumwright\Access\Approvals;
use Forumwright\Members\Handle;
use Forumwright\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('forumwright::layouts.app')]
#[Title('Create your account')]
final class Register extends Component
{
    public string $display_name = '';

    public string $handle = '';

    public string $email = '';

    public string $password = '';

    /** Left empty by people; bots fill every field. */
    public string $website = '';

    #[Locked]
    public int $startedAt = 0;

    public function mount(): void
    {
        $this->startedAt = now()->getTimestamp();
    }

    public function register(): mixed
    {
        abort_unless(app(Approvals::class)->signUpsOpen(), 403, __('forumwright::auth.registration_closed'));
        $this->handle = Handle::normalize($this->handle);
        $this->email = strtolower(trim($this->email));

        $key = 'register:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => __('forumwright::auth.throttle', ['seconds' => RateLimiter::availableIn($key)])]);
        }
        // A filled trap field or a form sent in under 3 s: refuse quietly, the way a real mistake looks.
        if ($this->website !== '' || now()->getTimestamp() - $this->startedAt < 3) {
            RateLimiter::hit($key, 3600);
            throw ValidationException::withMessages(['email' => __('forumwright::auth.try_again')]);
        }

        $data = $this->validate([
            'display_name' => ['required', 'string', 'min:1', 'max:80'],
            'handle' => Handle::rules(),
            'email' => ['required', 'string', 'email:strict', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', Password::min(10), 'max:1000'],
        ], [], [
            'display_name' => __('forumwright::members.display_name'),
            'handle' => __('forumwright::members.handle'),
        ]);
        RateLimiter::hit($key, 3600);

        $user = User::create($data);
        event(new Registered($user));
        Auth::login($user);
        session()->regenerate();

        return $this->redirectRoute('verification.notice', navigate: false);
    }

    public function render(): View
    {
        return view('forumwright::auth.register', ['open' => app(Approvals::class)->signUpsOpen()]);
    }
}
