<?php

namespace Forumwright\Http\Middleware;

use Closure;
use Forumwright\Pages\Pages;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * An address nothing else on the site has: one of the built pages, or not found. It runs before the session starts and
 * asks the settings only, so a crawler trying addresses costs what it did before there were pages.
 */
final class FindPage
{
    public function __construct(private readonly Pages $pages) {}

    public function handle(Request $request, Closure $next): Response
    {
        $slug = (string) $request->route('builtPage');
        $index = $this->pages->index();
        if (isset($index['old'][$slug]) && ! isset($index['map'][$slug])) {
            $now = array_search($index['old'][$slug], $index['map'], true);

            return $now === false ? abort(404) : redirect('/'.$now, 301);
        }
        abort_unless(isset($index['map'][$slug]), 404);

        return $next($request);
    }
}
