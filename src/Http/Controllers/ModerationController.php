<?php

namespace Forumwright\Http\Controllers;

use Forumwright\Models\User;
use Forumwright\Moderation\ModQueue;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/** /moderation: the queue, and what was decided (with reasons). For site moderators. */
final class ModerationController extends Controller
{
    public function index(Request $request, ModQueue $queue): View
    {
        $me = $request->user();
        abort_unless($me instanceof User && ModQueue::canUse($me), 403);
        $tab = $request->query('tab') === 'decided' ? 'decided' : 'queue';

        return view('forumwright::moderation.index', [
            'tab' => $tab, 'viewer' => $me,
            'items' => $tab === 'queue' ? $queue->items($me) : [],
            'history' => $tab === 'decided' ? $queue->history($me) : collect(),
        ]);
    }

    public function decide(Request $request, ModQueue $queue): RedirectResponse
    {
        $me = $request->user();
        abort_unless($me instanceof User && ModQueue::canUse($me), 403);
        $data = $request->validate([
            'type' => ['required', 'in:post,reply,message,profile,member'], 'id' => ['required', 'integer'],
            'action' => ['required', 'in:keep,remove,spam'], 'reason' => ['required', 'in:'.implode(',', ModQueue::REASONS)],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $queue->decide($me, $data['type'], (int) $data['id'], $data['action'], $data['reason'], $data['note'] ?? null);

        return redirect()->route('forumwright.moderation')->with('status', __('forumwright::moderation.done_'.$data['action']));
    }
}
