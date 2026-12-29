<?php

namespace Forumwright\Here;

use Forumwright\Door\Door;
use Forumwright\Models\User;
use Illuminate\Auth\Recaller;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Session\SessionManager;
use Illuminate\Support\Facades\Auth;

/**
 * Who is signed in here, for a page on another address. It only reads: no session gets longer, newer or a cookie of its own. So
 * it goes without the guard's user(), which would sign somebody in, and does by itself what every other page's middleware does:
 * the password's print in the session or the cookie (AuthenticateSession), the cookie's token, suspended and erased accounts
 * (Login, TouchLastSeen), and the door. Somebody who still owes the second step has no name in their session yet.
 */
final class Who
{
    public function __construct(private readonly SessionManager $sessions, private readonly Door $door) {}

    /** @return array{User, bool}|null them, and whether their session is alive; false: only "keep me signed in" is left */
    public function ask(Request $request): ?array
    {
        /** @var SessionGuard $guard */
        $guard = Auth::guard('web');
        $user = $this->inSession($request, $guard);
        $alive = $user !== null;
        $user ??= $this->keptSignedIn($request, $guard);
        if ($user === null || $user->suspended_at !== null || $user->anonymized_at !== null || ! $this->door->lets($user)) {
            return null;
        }
        $guard->setUser($user);
        $this->door->stayOutside(false);

        return [$user, $alive];
    }

    private function inSession(Request $request, SessionGuard $guard): ?User
    {
        /** @var Session $session */
        $session = $this->sessions->driver();
        $id = $request->cookies->get($session->getName());
        if (! is_string($id) || $id === '') {
            return null;
        }
        $session->setId($id);
        if ($session->handlerNeedsRequest()) { // sessions kept in the cookie itself
            $session->setRequestOnHandler($request);
        }
        $session->start(); // reads it. Nothing here saves it
        $who = $session->get($guard->getName());
        $print = $session->get('password_hash_'.Auth::getDefaultDriver());
        $user = $who === null ? null : $guard->getProvider()->retrieveById($who);

        return $user instanceof User && is_string($print) && self::fits($guard, $user, $print) ? $user : null;
    }

    private function keptSignedIn(Request $request, SessionGuard $guard): ?User
    {
        $cookie = $request->cookies->get($guard->getRecallerName());
        $kept = is_string($cookie) ? new Recaller($cookie) : null;
        $user = $kept !== null && $kept->valid() ? $guard->getProvider()->retrieveByToken($kept->id(), $kept->token()) : null; // compares in constant time

        return $user instanceof User && self::fits($guard, $user, $kept->hash()) ? $user : null;
    }

    /** The password is still the one they signed in with. Laravel wrote the hash itself there until lately. */
    private static function fits(SessionGuard $guard, User $user, string $print): bool
    {
        return hash_equals($guard->hashPasswordForCookie($user->getAuthPassword()), $print) || hash_equals($user->getAuthPassword(), $print);
    }
}
