<?php

namespace Forumwright\Http\Middleware;

use Closure;
use Forumwright\Door\Nowhere;
use Forumwright\Pages\Pages;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * An address nothing else on the site has: one of the built pages, or not found. It runs before the session starts and
 * asks the settings only, so a crawler trying addresses costs what it did before there were pages.
 */
final class FindPage
{
    public function __construct(private readonly Pages $pages, private readonly Nowhere $nowhere) {}

    public function handle(Request $request, Closure $next): Response
    {
        $slug = (string) $request->route('builtPage');
        $index = $this->pages->index();
        if (isset($index['old'][$slug]) && ! isset($index['map'][$slug])) {
            $now = array_search($index['old'][$slug], $index['map'], true);

            return $now === false ? $this->nowhere->handle($request) : redirect('/'.$now, 301);
        }
        if (! isset($index['map'][$slug])) {
            $this->nowhere->handle($request); // not found, or an address that only takes a form
        }

        return $next($request);
    }
}
