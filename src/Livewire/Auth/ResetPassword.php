<?php

namespace Forumwright\Livewire\Auth;

use Forumwright\Access\NewPassword;
use Forumwright\Access\ResetSecondStep;
use Forumwright\Door\Opening;
use Forumwright\Models\User;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('forumwright::layouts.app', ['door' => true])]
#[Title('Choose a new password')]
final class ResetPassword extends Component
{
    #[Locked]
    public string $token = '';

    #[Locked]
    public string $email = '';

    /** The link has run out or was used. Said the same when nobody has that address. */
    #[Locked]
    public bool $late = false;

    #[Locked]
    public bool $opening = false;

    public string $password = '';

    public function mount(string $token): void
    {
        $this->token = $token;
        $email = request()->query('email');
        $this->email = is_string($email) ? strtolower(trim($email)) : '';
        $user = $this->email === '' ? null : Password::getUser(['email' => $this->email]);
        $broker = Password::broker(Opening::BROKER); // the link from the opening day holds longer
        $this->opening = $user !== null && $broker instanceof PasswordBroker && $broker->tokenExists($user, $token);
        $this->late = $user === null || (! $this->opening && ! Password::tokenExists($user, $token));
    }

    public function resetPassword(): mixed
    {
        $this->validate([
            'password' => ['required', 'string', PasswordRule::min(10), 'max:1000'],
        ], ['required' => __('forumwright::auth.fill_in'), 'password.min' => __('forumwright::auth.password_short')]);
        $status = Password::broker($this->opening ? Opening::BROKER : null)->reset(
            ['email' => $this->email, 'password' => $this->password, 'token' => $this->token],
            function (User $user, string $password): void {
                app(NewPassword::class)->set($user, $password);
                app(ResetSecondStep::class)->byEmail($user);
            },
        );
        if ($status !== Password::PASSWORD_RESET) { // it ran out while they were choosing
            $this->late = true;

            return null;
        }
        session()->flash('status', __('forumwright::auth.password_reset'));

        return $this->redirectRoute('login', navigate: false);
    }

    public function render(): View
    {
        return view('forumwright::auth.reset');
    }
}
