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

#[Layout('forumwright::layouts.app', ['door' => true])]
#[Title('Create your account')]
final class Register extends Component
{
    public string $display_name = '';

    public string $handle = '';

    public string $email = '';

    public string $password = '';

    /** Left empty by people; bots fill every field. */
    public string $website = '';

    /** @var list<string> two that nobody has, when the one they picked is taken */
    #[Locked]
    public array $free = [];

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

        $this->free = [];
        try {
            $data = $this->fields();
        } catch (ValidationException $e) {
            if (isset($e->errors()['handle']) && preg_match(Handle::PATTERN, $this->handle)) {
                $this->free = Handle::free($this->handle, $this->display_name);
            }
            throw $e;
        }
        RateLimiter::hit($key, 3600);

        $user = User::create($data);
        event(new Registered($user));
        Auth::login($user);
        session()->regenerate();

        return $this->redirectRoute('verification.notice', navigate: false);
    }

    /** @return array<string, mixed> */
    private function fields(): array
    {
        return $this->validate([
            'display_name' => ['required', 'string', 'min:1', 'max:80'],
            'handle' => Handle::rules(),
            'email' => ['required', 'string', 'email:strict', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', Password::min(10), 'max:1000'],
        ], [
            'required' => __('forumwright::auth.fill_in'),
            'handle.regex' => __('forumwright::members.handle_help'),
            'email.email' => __('forumwright::auth.email_wrong'),
            'email.unique' => __('forumwright::auth.email_taken'),
            'password.min' => __('forumwright::auth.password_short'),
        ], [
            'display_name' => __('forumwright::members.display_name'),
            'handle' => __('forumwright::members.handle'),
        ]);
    }

    public function render(): View
    {
        return view('forumwright::auth.register', ['open' => app(Approvals::class)->signUpsOpen(), 'approval' => app(Approvals::class)->requiredForNewMembers()]);
    }
}
