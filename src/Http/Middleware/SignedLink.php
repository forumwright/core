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
        throw new InvalidSignatureException;
    }
}
