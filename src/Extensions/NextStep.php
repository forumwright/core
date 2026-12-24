<?php

namespace Forumwright\Extensions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The browser asks here again and again until the change is done or put back. */
final class NextStep
{
    public function __invoke(Request $request, Installs $installs): JsonResponse
    {
        abort_unless(Job::allows((string) $request->input('token')), 404);

        return response()->json($installs->next())->header('Cache-Control', 'no-store');
    }
}
