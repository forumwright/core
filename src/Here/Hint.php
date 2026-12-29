<?php

namespace Forumwright\Here;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * One small cookie that says "somebody is signed in", and nothing about whom, for the domain a connected address shares with this
 * site. A page there asks only when it's there. It's put right on every page of ours, so every way of being signed out takes it
 * along; one that happens on another device is noticed by the page itself, when the answer is empty.
 */
final class Hint
{
    public const NAME = 'fw_here';

    public function __construct(private readonly Addresses $addresses) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $has = $request->cookies->has(self::NAME);
        $in = Auth::guard('web')->hasUser();
        if ($has === $in || $response->headers->hasCacheControlDirective('public') || ($domain = $this->addresses->shared()) === null) {
            return $response;
        }
        $kept = $in && $request->cookies->has(Auth::guard('web')->getRecallerName());
        $response->headers->setCookie(Cookie::create(self::NAME, $in ? '1' : '', $in ? ($kept ? now()->addDays(400) : 0) : 1, '/', $domain, true, false, false, 'lax'));

        return $response;
    }
}
