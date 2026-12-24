<?php

namespace Forumwright\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** With indexing off, every response (pages, pictures, feeds) tells search engines to stay away. */
class IndexingHeader
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if (! config('forumwright.indexing')) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
