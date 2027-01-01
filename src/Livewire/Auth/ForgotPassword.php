<?php

namespace Forumwright\Livewire\Auth;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('forumwright::layouts.app', ['door' => true])]
#[Title('Reset your password')]
final class ForgotPassword extends Component
{
    public string $email = '';

    public bool $sent = false;

    public function send(): void
    {
        $this->validate(['email' => 'required|string|email|max:255'], ['required' => __('forumwright::auth.fill_in'), 'email.email' => __('forumwright::auth.email_wrong')]);
        $key = 'forgot:'.request()->ip();
        if (RateLimiter::hit($key, 3600) <= 5) { // counted first: many at the same moment are five, too
            Password::sendResetLink(['email' => strtolower(trim($this->email))]);
        }
        // Same answer whether or not the address has an account.
        $this->sent = true;
    }

    /** Nothing came: the form again, with the address still in it. */
    public function again(): void
    {
        $this->sent = false;
    }

    public function render(): View
    {
        return view('forumwright::auth.forgot');
    }
}
