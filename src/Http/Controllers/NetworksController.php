<?php

namespace Forumwright\Http\Controllers;

use Forumwright\Models\User;
use Forumwright\Networks\Answers;
use Forumwright\Networks\Networks;
use Forumwright\Networks\Outsiders;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** A member's one-time answer about other networks, and what a moderator does about someone who writes from one. */
final class NetworksController
{
    public function answer(Request $request, Answers $answers): RedirectResponse
    {
        $me = $request->user();
        abort_unless($me instanceof User, 403);
        $networks = array_values(array_intersect($answers->open($me), array_filter((array) $request->input('networks'), 'is_string')));
        $answers->save($me, $networks, $yes = $request->boolean('share'));

        return back()->with('status', $yes && $networks !== [] ? __('forumwright::networks.said_yes', ['networks' => Networks::sentence($networks)]) : __('forumwright::networks.said_no'));
    }

    public function person(Request $request, int $id, Outsiders $outsiders): RedirectResponse
    {
        $me = $request->user();
        abort_unless($me instanceof User && Outsiders::may($me), 403);
        $who = $outsiders->card($id, $me);
        abort_if($who === null, 404);
        $said = match ((string) $request->input('do')) {
            'block' => 'blocked', 'unblock' => 'unblocked', 'remove' => 'removed_all', default => abort(400),
        };
        $said === 'removed_all' ? $outsiders->removeAll($me, $id) : $outsiders->block($me, $id, $said === 'blocked');

        return back()->with('status', __('forumwright::networks.'.$said, ['name' => $who['user']->display_name]));
    }
}
