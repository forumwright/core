<?php

namespace Forumwright\Http\Controllers;

use Forumwright\Forum\TagAccess;
use Forumwright\Members\Mutes;
use Forumwright\Members\MuteTargets;
use Forumwright\Models\Tag;
use Forumwright\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Controller;

/** Settings → Muted, and the Mute / Unmute buttons around the site (plain forms). */
final class MuteController extends Controller
{
    private const PER_PAGE = 50;

    public function index(Request $request, Mutes $mutes, MuteTargets $targets, TagAccess $tags): View
    {
        /** @var User $me */
        $me = $request->user();
        $m = $mutes->of($me);
        // Newest first, a page at a time. What has closed since keeps its line, without its name, so it can be unmuted.
        $lists = [];
        foreach (['people' => 'person', 'tags' => 'tag', 'groups' => 'group', 'threads' => 'thread'] as $key => $kind) {
            $ids = array_map('intval', array_reverse($m[$kind]));
            $page = max(1, min($request->integer($key), (int) ceil(count($ids) / self::PER_PAGE)));
            $ids = array_slice($ids, ($page - 1) * self::PER_PAGE, self::PER_PAGE);
            $seen = $targets->seenBy($me, $kind, $ids);
            $lists[$key] = [$kind, (new LengthAwarePaginator(array_map(fn (int $id) => [$id, $seen->get($id)], $ids), count($m[$kind]), self::PER_PAGE, $page,
                ['path' => $request->url(), 'pageName' => $key, 'query' => $request->query()]))->fragment('mute-'.$key)];
        }

        return view('forumwright::settings.muted', [
            'words' => $m['word'],
            'lists' => $lists,
            'allTags' => $tags->visible($me)->reject(fn (Tag $t) => in_array((string) $t->id, $m['tag'], true))->values(),
        ]);
    }

    public function store(Request $request, Mutes $mutes): RedirectResponse
    {
        $data = $request->validate(['kind' => ['required', 'in:'.implode(',', Mutes::KINDS)], 'value' => ['required', 'string', 'max:60']]);
        /** @var User $me */
        $me = $request->user();
        $mutes->mute($me, $data['kind'], $data['value']);

        return back()->with('status', __('forumwright::members.muted_'.$data['kind']));
    }

    public function destroy(Request $request, Mutes $mutes): RedirectResponse
    {
        $data = $request->validate(['kind' => ['required', 'in:'.implode(',', Mutes::KINDS)], 'value' => ['required', 'string', 'max:60']]);
        /** @var User $me */
        $me = $request->user();
        $mutes->unmute($me, $data['kind'], $data['value']);

        return back()->with('status', __('forumwright::members.unmuted'));
    }
}
