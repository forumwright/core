<?php

namespace Forumwright\Here;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response as Answer;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * In front of everything under /here: only an address the owner connected gets through, before anybody's session is looked at.
 * Without one there's nothing here. What goes out sets no cookie, and nobody keeps it.
 */
final class Connected
{
    /** A minute, from one place on the internet, which can be a whole school: a page that asks in a circle can't keep the server busy. */
    private const ASKS = 300;

    private const DOES = 60;

    public function __construct(private readonly Addresses $addresses) {}

    public function handle(Request $request, Closure $next, string $how = ''): Response
    {
        $known = $this->addresses->all();
        if ($known === []) {
            return $this->plain(404);
        }
        $said = $request->headers->all('Origin');
        $origin = count($said) === 1 && in_array($said[0], $known, true) ? $said[0] : null;
        if ($origin === null) {
            if ($how === 'leave') { // somebody pressed "Sign out" and we can't tell where: nobody is signed out for that, but the button is in sight
                return redirect()->route('forumwright.home', status: 303);
            }

            return $this->plain($request->isMethod('GET') ? 404 : 403);
        }
        $request->attributes->set('here.origin', $origin);
        if ($how === 'leave') { // a form that leads through here, with the session and its cookies as on every page
            return $next($request);
        }
        $changes = ! $request->isMethodSafe();
        $key = ($changes ? 'here-do:' : 'here:').$request->ip();
        if (RateLimiter::tooManyAttempts($key, $changes ? self::DOES : self::ASKS)) {
            $response = $this->plain(429);
        } else {
            RateLimiter::hit($key);
            $response = $request->isMethod('OPTIONS')
                ? new Answer('', 204, ['Access-Control-Allow-Methods' => 'POST', 'Access-Control-Allow-Headers' => 'Content-Type', 'Access-Control-Max-Age' => '600'])
                : $next($request);
        }
        $response->headers->add(['Access-Control-Allow-Origin' => $origin, 'Access-Control-Allow-Credentials' => 'true', 'Vary' => 'Origin', 'Cache-Control' => 'no-store, private']);
        $response->headers->remove('Set-Cookie');

        return $response;
    }

    private function plain(int $status): Answer
    {
        return new Answer('', $status, ['Vary' => 'Origin', 'Cache-Control' => 'no-store, private', 'Content-Type' => 'text/plain']);
    }
}
