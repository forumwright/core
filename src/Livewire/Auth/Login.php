<?php

namespace Forumwright\Livewire\Auth;

use Filament\Auth\MultiFactor\App\AppAuthentication;
use Forumwright\Access\Approvals;
use Forumwright\Access\PasswordGuesses;
use Forumwright\Import\LegacyPasswords;
use Forumwright\Models\User;
use Forumwright\View\Beside;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('forumwright::layouts.app', ['door' => true])]
#[Title('Sign in')]
final class Login extends Component
{
    public string $login = '';

    public string $password = '';

    public bool $remember = false;

    /** Session key: whose password was right, while we wait for their code. */
    private const WAITING = 'login.waiting';

    #[Locked]
    public bool $askCode = false;

    /** Too many wrong passwords for this name: the way out is the email. */
    #[Locked]
    public bool $guessed = false;

    #[Locked]
    public bool $recovery = false;

    public string $code = '';

    public function authenticate(): mixed
    {
        $this->validate(['login' => 'required|string|max:255', 'password' => 'required|string|max:1000'], ['required' => __('forumwright::auth.fill_in')]);
        $key = 'login:'.Str::lower($this->login).'|'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            event(new Lockout(request()));
            throw ValidationException::withMessages(['login' => __('forumwright::auth.throttle', ['seconds' => RateLimiter::availableIn($key)])]);
        }

        // Email or @handle.
        $field = str_contains($this->login, '@') && ! str_starts_with($this->login, '@') ? 'email' : 'handle';
        $value = PasswordGuesses::name($this->login);

        [$back, $wait] = app(PasswordGuesses::class)->take($field, $value);
        if ($this->guessed = $wait > 0) {
            throw ValidationException::withMessages(['login' => PasswordGuesses::wait($wait)]);
        }
        LegacyPasswords::upgrade($field, $value, $this->password); // an imported member's old password, once
        $user = null; // set once the password is right
        $unreadable = false; // their authenticator's secret, with this site's APP_KEY
        $in = Auth::attemptWhen([$field => $value, 'password' => $this->password], function (User $u) use (&$user, &$unreadable): bool {
            $user = $u;

            try {
                return ! self::barred($u) && blank($u->getAppAuthenticationSecret());
            } catch (DecryptException) {
                $unreadable = true;

                return false;
            }
        }, $this->remember);
        if (! $user instanceof User) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['login' => __('forumwright::auth.failed')]);
        }
        $back();
        if (self::barred($user)) {
            throw ValidationException::withMessages(['login' => $user->anonymized_at === null && filled($user->suspended_reason)
                ? __('forumwright::auth.suspended_because', ['reason' => $user->suspended_reason]) : __('forumwright::auth.suspended')]);
        }
        RateLimiter::clear($key);
        if ($unreadable) {
            throw ValidationException::withMessages(['login' => __('forumwright::auth.code_unreadable')]);
        }
        if (! $in) {
            // Whoever set up an authenticator app is asked for its code too. Who's signing in stays on the server.
            session([self::WAITING => ['id' => $user->id, 'password' => hash('sha256', $user->getAuthPassword()), 'remember' => $this->remember, 'until' => now()->addMinutes(10)->getTimestamp()]]);
            $this->reset('password', 'code', 'recovery');
            $this->askCode = true;

            return null;
        }

        return $this->enter();
    }

    /** The second step: the authenticator app's code, or one of the recovery codes. */
    public function confirmCode(): mixed
    {
        $this->validate(['code' => 'required|string|max:60'], ['required' => __('forumwright::auth.fill_in')], ['code' => __('forumwright::auth.code')]);
        $waiting = (array) session(self::WAITING);
        $user = ($waiting['until'] ?? 0) >= now()->getTimestamp() ? User::query()->find($waiting['id']) : null;
        $secret = $user?->getAppAuthenticationSecret();
        if ($user === null || blank($secret) || self::barred($user) || ! hash_equals($waiting['password'] ?? '', hash('sha256', $user->getAuthPassword()))) {
            $this->startOver();
            throw ValidationException::withMessages(['login' => __('forumwright::auth.code_late')]);
        }
        $key = 'login-code:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            event(new Lockout(request()));
            throw ValidationException::withMessages(['code' => __('forumwright::auth.throttle', ['seconds' => RateLimiter::availableIn($key)])]);
        }
        RateLimiter::hit($key, 300);
        $app = AppAuthentication::make()->recoverable();
        $code = (string) preg_replace('/\s+/', '', $this->code);
        if (! ($this->recovery ? $app->verifyRecoveryCode($code, $user) : $app->verifyCode($code, $secret, shouldPreventCodeReuse: true))) {
            $this->code = '';
            throw ValidationException::withMessages(['code' => __($this->recovery ? 'forumwright::auth.recovery_wrong' : 'forumwright::auth.code_wrong')]);
        }
        RateLimiter::clear($key);
        Auth::login($user, (bool) $waiting['remember']);

        return $this->enter();
    }

    /** Between the app's code and a recovery code. */
    public function otherCode(): void
    {
        $this->recovery = ! $this->recovery;
        $this->code = '';
        $this->resetValidation();
    }

    public function startOver(): void
    {
        session()->forget(self::WAITING);
        $this->reset('askCode', 'recovery', 'code', 'password');
        $this->resetValidation();
    }

    private function enter(): mixed
    {
        session()->forget(self::WAITING);
        session()->regenerate();

        return $this->redirectIntended(route('forumwright.home'), navigate: false);
    }

    private static function barred(User $user): bool
    {
        return $user->isSuspended() || $user->anonymized_at !== null;
    }

    public function render(): View
    {
        return view('forumwright::auth.login', ['inside' => app(Beside::class)->open(), 'signUps' => app(Approvals::class)->signUpsOpen()]);
    }
}
