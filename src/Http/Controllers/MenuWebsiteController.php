<?php

namespace Forumwright\Http\Controllers;

use Forumwright\Menu\Website;
use Illuminate\Http\JsonResponse;

/** For the menu builder's "Add a link": the pages of the website beside this community. On its own, so the search never waits for a slow website. */
final class MenuWebsiteController
{
    public function __invoke(Website $website): JsonResponse
    {
        return response()->json($website->pages());
    }
}
