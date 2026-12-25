<?php

namespace Forumwright\Http\Controllers;

use Forumwright\Errors\NotHere;
use Forumwright\Models\Poll;
use Forumwright\Models\User;
use Forumwright\Polls\Polls;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class PollController
{
    /** A vote (or "take back my vote"): the card comes back redrawn for a page that asked, else a reload. */
    public function vote(Request $request, int $poll, Polls $polls): JsonResponse|RedirectResponse
    {
        $p = Poll::query()->with(['options', 'post'])->findOrFail($poll);
        /** @var User $me */
        $me = $request->user();
        $ids = $request->boolean('clear') ? [] : array_values(array_map('intval', (array) $request->input('options', [])));
        try {
            $polls->vote($me, $p, $ids);
        } catch (AuthorizationException) {
            NotHere::orRefused($me, $p->post, $p);
        } catch (ValidationException $e) {
            if ($request->expectsJson()) {
                return response()->json(['error' => collect($e->errors())->flatten()->first()], 422);
            }

            return redirect()->to($p->post->url().'#poll-'.$p->id)->withErrors($e->errors());
        }

        return $this->answer($request, $p);
    }

    public function end(Request $request, int $poll, Polls $polls): JsonResponse|RedirectResponse
    {
        $p = Poll::query()->with(['options', 'post'])->findOrFail($poll);
        /** @var User $me */
        $me = $request->user();
        try {
            $polls->end($me, $p);
        } catch (AuthorizationException) {
            NotHere::orRefused($me, $p->post, $p);
        }

        return $this->answer($request, $p);
    }

    private function answer(Request $request, Poll $p): JsonResponse|RedirectResponse
    {
        $p = $p->fresh(['options', 'post']) ?? $p;

        return $request->expectsJson()
            ? response()->json(['html' => view('forumwright::polls.card', ['poll' => $p])->render()])
            : redirect()->to($p->post->url().'#poll-'.$p->id);
    }
}
