<?php

namespace Forumwright\Http\Controllers;

use Forumwright\Models\User;
use Forumwright\Moderation\ModQueue;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;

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
            'type' => ['required', 'in:'.implode(',', ModQueue::types())], 'id' => ['required', 'integer'],
            'action' => ['required', 'in:keep,remove,spam'], 'reason' => [Rule::requiredIf(fn () => $request->input('type') !== 'member' && $request->input('action') !== 'keep'), 'nullable', 'in:'.implode(',', ModQueue::REASONS)],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $queue->decide($me, $data['type'], (int) $data['id'], $data['action'], $data['reason'] ?? '', $data['note'] ?? null);

        $said = match (true) {
            $data['type'] !== 'member' => __('forumwright::moderation.done_'.$data['action']),
            $data['action'] === 'keep' => trans_choice('forumwright::moderation.let_in', 1),
            default => __('forumwright::moderation.'.(($data['reason'] ?? $data['note'] ?? '') === '' ? 'turned_away_only' : 'turned_away')),
        };

        return redirect()->route('forumwright.moderation')->with('status', $said);
    }
}
