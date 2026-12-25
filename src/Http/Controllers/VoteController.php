<?php

namespace Forumwright\Http\Controllers;

use Forumwright\Errors\NotHere;
use Forumwright\Groups\Posting;
use Forumwright\Models\Post;
use Forumwright\Models\Reply;
use Forumwright\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;

/** An upvote, on or off: a plain form (works without JavaScript), answered as JSON for the page's own script. */
final class VoteController extends Controller
{
    public function toggle(Request $request, string $type, int $id, Posting $posting): JsonResponse|RedirectResponse
    {
        $me = $request->user();
        if (! $me instanceof User) {
            return $request->expectsJson()
                ? response()->json(['login' => route('login')], 401)
                : redirect()->guest(route('login'));
        }
        $subject = $type === 'reply' ? Reply::query()->findOrFail($id) : Post::query()->findOrFail($id);
        try {
            $voted = $posting->vote($me, $subject);
        } catch (AuthorizationException) {
            NotHere::orRefused($me, $subject);
        } catch (ValidationException) {
            abort(429); // too many votes in a minute: it stays as it was
        }
        $score = (int) $subject->newQuery()->whereKey($id)->value('score');

        return $request->expectsJson() ? response()->json(['voted' => $voted, 'score' => $score]) : back();
    }
}
