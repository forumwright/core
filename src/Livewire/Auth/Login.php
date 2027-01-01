<?php

namespace Forumwright\Livewire\Auth;

use Filament\Auth\MultiFactor\App\AppAuthentication;
use Forumwright\Access\AccessResolver;
use Forumwright\Access\Approvals;
use Forumwright\Access\PasswordGuesses;
use Forumwright\Access\ResetSecondStep;
use Forumwright\Access\SecondStepTries;
use Forumwright\Access\TwoFactor;
use Forumwright\Access\WayIn;
use Forumwright\Import\LegacyPasswords;
use Forumwright\Joining\Questions;
use Forumwright\Models\Passkey;
use Forumwright\Models\Role;
use Forumwright\Models\User;
use Forumwright\Passkeys\Passkeys;
use Forumwright\Passkeys\Site;
use Forumwright\View\Beside;
use Illuminate\Auth\Events\Lockout;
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

    #[Locked]
    public bool $askCode = false;

    /** Too many wrong passwords for this name: the way out is the email. */
    #[Locked]
    public bool $guessed = false;

    #[Locked]
    public bool $recovery = false;

    /** They have an authenticator app, and so its codes. */
    #[Locked]
    public bool $app = true;

    /** They have a passkey that works on this address. */
    #[Locked]
    public bool $passkey = false;

    /** Why none of their passkeys can be used: the site has a new address ("moved"), or no passkeys at all right now ("off"). */
    #[Locked]
    public string $apart = '';

    /** They run this community: nobody else can help them, but a file on the server can (ResetSecondStep). */
    #[Locked]
    public bool $owner = false;

    /** The file is there, and the site can't delete it. */
    #[Locked]
    public bool $fileStays = false;

    public string $code = '';

    public function mount(): void
    {
        app(Questions::class)->spareBuyer();
    }

    public function authenticate(WayIn $door, TwoFactor $two, Passkeys $passkeys, ResetSecondStep $reset, AccessResolver $access): mixed
    {
        $this->validate(['login' => 'required|string|max:255', 'password' => 'required|string|max:1000'], ['required' => __('forumwright::auth.fill_in')]);
        $key = 'login:'.Str::lower($this->login).'|'.request()->ip();
        if (RateLimiter::hit($key, 60) > 5) { // counted first, as PasswordGuesses does: many at the same moment are five, too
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
        $user = $byFile = null; // set once the password is right
        $in = Auth::attemptWhen([$field => $value, 'password' => $this->password], function (User $u) use (&$user, &$byFile, $door, $two, $reset): bool {
            $user = $u;
            $byFile = ! $door->barred($u) && $two->on($u) ? $reset->byFile($u, $this->password) : null;

            return ! $door->barred($u) && ! $two->on($u);
        }, $this->remember);
        if (! $user instanceof User) {
            throw ValidationException::withMessages(['login' => __('forumwright::auth.failed')]);
        }
        $back();
        if ($door->barred($user)) {
            throw ValidationException::withMessages(['login' => $door->why($user)]);
        }
        RateLimiter::clear($key);
        if (! $in) {
            // Whoever has a second step is asked for it too.
            $theirs = $passkeys->of($user);
            $this->passkey = $theirs->contains(fn (Passkey $p) => $p->worksHere());
            $this->apart = $this->passkey || $theirs->isEmpty() ? '' : (Site::id() === null ? 'off' : (Site::offered() ? 'moved' : 'moved_only'));
            if (! $this->passkey && ! $two->readable($user)) { // the app's secret, with this site's APP_KEY
                throw ValidationException::withMessages(['login' => __('forumwright::auth.code_unreadable')]);
            }
            $door->wait($user, $this->remember);
            $this->reset('password', 'code');
            $this->app = $two->hasApp($user);
            $this->recovery = ! $this->app; // without an app, a recovery code is what can be typed
            $this->owner = $access->rolesFor($user)->contains(fn (Role $r) => $r->grants_all);
            $this->fileStays = $byFile === false;
            $this->askCode = true;

            return null;
        }

        $next = $door->entered();
        if ($byFile === true) {
            session()->flash('status', __('forumwright::two_factor.reset_done'));
            $next = route('forumwright.settings.two-factor');
        }

        return $this->redirect($next, navigate: false);
    }

    /** The second step: the authenticator app's code, or one of the recovery codes. */
    public function confirmCode(WayIn $door, TwoFactor $two, SecondStepTries $tries): mixed
    {
        $this->validate(['code' => 'required|string|max:60'], ['required' => __('forumwright::auth.fill_in')], ['code' => __('forumwright::auth.code')]);
        $user = $door->waiting();
        if ($user === null || ! $two->on($user)) {
            $this->startOver($door);
            throw ValidationException::withMessages(['login' => __('forumwright::auth.code_late')]);
        }
        if (($wait = $tries->waits($user)) !== null) {
            throw ValidationException::withMessages(['code' => $wait]);
        }
        $key = 'login-code:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            event(new Lockout(request()));
            throw ValidationException::withMessages(['code' => __('forumwright::auth.throttle', ['seconds' => RateLimiter::availableIn($key)])]);
        }
        RateLimiter::hit($key, 300);
        if (! $two->readable($user)) {
            throw ValidationException::withMessages(['code' => __('forumwright::auth.code_unreadable')]);
        }
        $this->recovery = $this->recovery || ! $two->hasApp($user);
        $app = AppAuthentication::make()->recoverable();
        $code = (string) preg_replace('/\s+/', '', $this->code);
        if (! ($this->recovery ? $app->verifyRecoveryCode($code, $user) : $app->verifyCode($code, (string) $user->getAppAuthenticationSecret(), shouldPreventCodeReuse: true))) {
            $this->code = '';
            $tries->wrong($user);
            throw ValidationException::withMessages(['code' => __($this->recovery ? 'forumwright::auth.recovery_wrong' : 'forumwright::auth.code_wrong')]);
        }
        RateLimiter::clear($key);
        $tries->clear($user);
        $next = $door->afterWaiting($user);
        if ($this->recovery) {
            // The next page says how many are left; with none, every page says what to do now (two-factor-left).
            session()->flash(TwoFactor::LEFT, $two->signedInWithRecoveryCode($user));
        }

        return $this->redirect($next, navigate: false);
    }

    /** Between the app's code and a recovery code. */
    public function otherCode(): void
    {
        $this->recovery = ! $this->app || ! $this->recovery;
        $this->code = '';
        $this->resetValidation();
    }

    public function startOver(WayIn $door): void
    {
        $door->forget();
        $this->reset('askCode', 'recovery', 'app', 'passkey', 'apart', 'owner', 'fileStays', 'code', 'password');
        $this->resetValidation();
    }

    public function render(): View
    {
        return view('forumwright::auth.login', ['withPasskeys' => ! $this->askCode && app(Passkeys::class)->inUse(), 'inside' => app(Beside::class)->open(), 'signUps' => app(Approvals::class)->signUpsOpen()]);
    }
}
