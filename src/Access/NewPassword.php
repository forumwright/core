<?php

namespace Forumwright\Access;

use Forumwright\Mail\Owed;
use Forumwright\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * The one way an account gets another password: whoever knew the old one, or got in with it, is out. Every page also compares
 * the session with the password (AuthenticateSession), so this holds for sessions in files or Redis too.
 */
final class NewPassword
{
    public function set(User $user, string $password): void
    {
        // The old forum's password would otherwise go on working, and an address somebody else asked for could still be confirmed.
        $user->forceFill(['password' => $password, 'legacy_password' => null, 'remember_token' => Str::random(60), 'pending_email' => null])->save();
        Password::deleteToken($user);
        DB::table('opening_tokens')->where('email', $user->email)->delete(); // the link from the opening day stops working, too
        $this->signOutOthers($user);
        event(new PasswordReset($user));
        $owed = app(Owed::class);
        $owed->forget($user, Owed::RESET, Owed::NEW_ADDRESS);
        $owed->send($user, Owed::PASSWORD_CHANGED);
    }

    /** Every session and "keep me signed in" but this browser's, once the account has another password hash and remember_token. */
    public function signOutOthers(User $user): void
    {
        // Not through WayIn: nobody comes in here. This browser is signed in as them already, and only gets a session of its own.
        if (Auth::id() === $user->id) {
            Auth::login($user, request()->cookies->has(Auth::guard('web')->getRecallerName()));
        }
        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))->where('user_id', $user->id)->where('id', '!=', session()->getId())->delete();
        }
    }
}
