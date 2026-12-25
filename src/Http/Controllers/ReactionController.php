<?php

namespace Forumwright\Http\Controllers;

use Forumwright\Errors\NotHere;
use Forumwright\Forum\PostAccess;
use Forumwright\Models\Post;
use Forumwright\Models\Reply;
use Forumwright\Models\User;
use Forumwright\Reactions\Reactions;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;

/** React to a post or reply: a plain form (works without JavaScript), answered as JSON for the picker. */
final class ReactionController extends Controller
{
    public function react(Request $request, string $type, int $id, Reactions $reactions): JsonResponse|RedirectResponse
    {
        $me = $request->user();
        $json = $request->expectsJson();
        if (! $me instanceof User) {
            $login = redirect()->guest(route('login')); // and back here after signing in

            return $json ? response()->json(['login' => $login->getTargetUrl()], 401) : $login;
        }
        $data = $request->validate(['kind' => ['nullable', 'string', 'max:16'], 'big' => ['nullable', 'boolean'],
            'words' => ['nullable', 'string', 'max:2000'], 'nth' => ['nullable', 'integer', 'min:0', 'max:9999']]);
        $subject = $this->subject($type, $id);
        $kind = ($data['kind'] ?? '') === '' ? null : (string) $data['kind'];
        // The plain form's buttons switch it on and off; the picker always says which it wants.
        if (! $json && $kind !== null && $reactions->state($me, $subject)['mine'] === $kind) {
            $kind = null;
        }
        try {
            $used = $reactions->react($me, $subject, $kind, (bool) ($data['big'] ?? false), $data['words'] ?? null, (int) ($data['nth'] ?? 0));
        } catch (AuthorizationException) {
            if (! $json || ! app(PostAccess::class)->knows($me, $subject instanceof Post ? $subject : $subject->post)) {
                NotHere::orRefused($me, $subject);
            }

            return response()->json(['message' => __('forumwright::reactions.not_here')], 403);
        } catch (ValidationException $e) {
            return $json ? response()->json(['message' => $e->getMessage()], 422) : back()->withErrors($e->errors());
        }

        return $json ? response()->json($reactions->state($me, $subject) + ($used ? ['message' => __('forumwright::reactions.big_used')] : [])) : back();
    }

    /** Whether today's big one is still there: asked when someone starts holding one down. */
    public function big(Request $request, Reactions $reactions): JsonResponse
    {
        $me = $request->user();

        return response()->json(['left' => $me instanceof User && $reactions->bigOn() && $reactions->bigLeft($me)])->header('Cache-Control', 'no-store');
    }

    /** The names behind a count: three for the card, or up to a hundred when asked for them all. */
    public function who(Request $request, string $type, int $id, Reactions $reactions): JsonResponse
    {
        $viewer = $request->user() instanceof User ? $request->user() : null;
        $kind = (string) $request->query('kind', '');
        try {
            $who = $reactions->who($viewer, $this->subject($type, $id), $kind === '' ? null : $kind, (string) $request->query('spot', ''), $request->boolean('all') ? 100 : 3);
        } catch (AuthorizationException) {
            abort(404);
        }

        return response()->json($who)->header('Cache-Control', 'no-store');
    }

    private function subject(string $type, int $id): Post|Reply
    {
        return $type === 'reply' ? Reply::query()->findOrFail($id) : Post::query()->findOrFail($id);
    }
}
