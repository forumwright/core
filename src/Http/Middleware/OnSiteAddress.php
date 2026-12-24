<?php

namespace Forumwright\Http\Middleware;

use Closure;
use Forumwright\Support\SiteAddress;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** For answers that others keep: search engines, feed readers, other networks, a cache in front of the site. */
final class OnSiteAddress
{
    public function handle(Request $request, Closure $next): Response
    {
        return SiteAddress::during(fn () => $next($request));
    }
}
