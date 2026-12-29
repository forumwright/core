<?php

namespace Forumwright\Access;

use Forumwright\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * The one way into an account, whatever proved who it is: the password, a code after it, or a passkey. Who may not come in,
 * who still owes a second step, and what happens at the door are decided here and nowhere else.
 */
final class WayIn
{
    /** Session key: whose password was right, while we wait for their second step. */
    private const WAITING = 'login.waiting';

    private const MINUTES = 10;

    /** Suspended, or erased. Said only to someone who proved it's their account. */
    public function barred(User $user): bool
    {
        return $user->isSuspended() || $user->anonymized_at !== null;
    }

    public function why(User $user): string
    {
        return $user->anonymized_at === null && filled($user->suspended_reason)
            ? __('forumwright::auth.suspended_because', ['reason' => $user->suspended_reason]) : __('forumwright::auth.suspended');
    }

    /** The password was right, and there's a second step. Who's signing in stays on the server. */
    public function wait(User $user, bool $remember): void
    {
        session([self::WAITING => ['id' => $user->id, 'password' => self::print($user), 'remember' => $remember, 'until' => now()->addMinutes(self::MINUTES)->getTimestamp()]]);
    }

    /** Whose second step we wait for: null when it's too late, or the account changed since. */
    public function waiting(): ?User
    {
        $w = (array) session(self::WAITING);
        $user = ($w['until'] ?? 0) >= now()->getTimestamp() ? User::query()->find($w['id']) : null;

        return $user !== null && ! $this->barred($user) && hash_equals($w['password'] ?? '', self::print($user)) ? $user : null;
    }

    public function forget(): void
    {
        session()->forget(self::WAITING);
    }

    /** The second step was right too. */
    public function afterWaiting(User $user): string
    {
        return $this->enter($user, (bool) (((array) session(self::WAITING))['remember'] ?? false));
    }

    public function enter(User $user, bool $remember): string
    {
        Auth::login($user, $remember);

        return $this->entered();
    }

    /** Signed in a moment ago: a new session id, and the page they were on their way to. */
    public function entered(): string
    {
        $this->forget();
        session()->regenerate();

        return (string) session()->pull('url.intended', route('forumwright.home'));
    }

    private static function print(User $user): string
    {
        return hash('sha256', $user->getAuthPassword());
    }
}
