<?php

namespace Forumwright\Livewire\Auth;

use Forumwright\Access\NewPassword;
use Forumwright\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('forumwright::layouts.app')]
#[Title('Choose a new password')]
final class ResetPassword extends Component
{
    #[Locked]
    public string $token = '';

    public string $email = '';

    public string $password = '';

    public function mount(string $token): void
    {
        $this->token = $token;
        $this->email = (string) request()->query('email', '');
    }

    public function resetPassword(): mixed
    {
        $this->validate([
            'email' => 'required|string|email|max:255',
            'password' => ['required', 'string', PasswordRule::min(10), 'max:1000'],
        ]);
        $status = Password::reset(
            ['email' => strtolower(trim($this->email)), 'password' => $this->password, 'token' => $this->token],
            fn (User $user, string $password) => app(NewPassword::class)->set($user, $password),
        );
        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => __($status)]);
        }
        session()->flash('status', __('forumwright::auth.password_reset'));

        return $this->redirectRoute('login', navigate: false);
    }

    public function render(): View
    {
        return view('forumwright::auth.reset');
    }
}
