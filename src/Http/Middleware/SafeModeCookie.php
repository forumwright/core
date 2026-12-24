<?php

namespace Forumwright\Http\Middleware;

use Closure;
use Forumwright\ForumwrightServiceProvider;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps safe mode on while the admin clicks around (?safe-mode=<key> sets a session cookie;
 * ?safe-mode=off clears it). Only pushed in a request that is already in safe mode.
 */
final class SafeModeCookie
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $given = $request->query('safe-mode');
        if (is_string($given) && ($given === 'off' || hash_equals(ForumwrightServiceProvider::safeModeKey(), $given))) {
            $response->headers->setCookie($given === 'off'
                ? Cookie::create(ForumwrightServiceProvider::SAFE_MODE_COOKIE)->withExpires(1)
                : Cookie::create(ForumwrightServiceProvider::SAFE_MODE_COOKIE, $given, 0, '/', null, $request->isSecure(), true, false, 'lax'));
        }

        return $response;
    }
}
