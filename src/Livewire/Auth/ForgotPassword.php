<?php

namespace Forumwright\Livewire\Auth;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('forumwright::layouts.app')]
#[Title('Reset your password')]
final class ForgotPassword extends Component
{
    public string $email = '';

    public bool $sent = false;

    public function send(): void
    {
        $this->validate(['email' => 'required|string|email|max:255']);
        $key = 'forgot:'.request()->ip();
        if (! RateLimiter::tooManyAttempts($key, 5)) {
            RateLimiter::hit($key, 3600);
            Password::sendResetLink(['email' => strtolower(trim($this->email))]);
        }
        // Same answer whether or not the address has an account.
        $this->sent = true;
    }

    public function render(): View
    {
        return view('forumwright::auth.forgot');
    }
}
