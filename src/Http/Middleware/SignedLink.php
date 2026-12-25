<?php

namespace Forumwright\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Symfony\Component\HttpFoundation\Response;

/** A link from an email: SiteAddress::signed(), or one sent before that, which has the address in its signature. */
final class SignedLink
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->hasValidSignature(false) || $request->hasValidSignature()) {
            return $next($request);
        }

        // Too old, or cut off on its way: where to get a new one, instead of "not open to you".
        return match ($request->route()?->getName()) {
            'verification.verify' => redirect()->route('verification.notice')->with('link', 'late'),
            'forumwright.settings.email.confirm' => redirect()->route('forumwright.settings.email')->with('status', __('forumwright::members.email_link_old')),
            default => throw new InvalidSignatureException,
        };
    }
}
