<?php

namespace Forumwright\Http\Controllers;

use Forumwright\Members\FirstLooks;
use Forumwright\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * The editor showing itself (resources/js/first-look.js): asked for when someone who hasn't seen it starts writing, or by
 * "Show me how" in the "/" menu. Its words come with the answer, so no page carries them.
 */
final class FirstLookController extends Controller
{
    public function __invoke(Request $request, FirstLooks $looks): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        if ($request->input('do') === 'done') {
            $looks->done($user, FirstLooks::EDITOR);

            return response()->json(['ok' => true]);
        }

        return $request->input('do') === 'again' || $looks->shows($user, FirstLooks::EDITOR)
            ? response()->json(['show' => true, 'words' => __('forumwright::first-look')])
            : response()->json(['show' => false]);
    }
}
