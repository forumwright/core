<?php

namespace Forumwright\Http\Controllers;

use Forumwright\Embeds\Embeds;
use Forumwright\Embeds\Sites;
use Forumwright\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;

/** The editor asks what its links will look like (resources/js/editor-embeds.js). */
final class EmbedController extends Controller
{
    public function look(Request $request, Embeds $embeds): JsonResponse
    {
        $said = $request->validate([
            'links' => ['required', 'array', 'max:50'],
            // A page on the web, or a place here. Nothing else can be a link in a post that opens up.
            'page' => ['sometimes', 'boolean'],
            'links.*.url' => ['required', 'string', 'max:2000', 'regex:~^(?:https?://|/(?![/\\\\]))\S+$~i'],
            'links.*.show' => ['nullable', Rule::in(Embeds::CHOICES)],
            'links.*.alone' => ['required', 'boolean'],
            'links.*.quiet' => ['required', 'boolean'],
        ]);
        /** @var User $writer */
        $writer = $request->user();
        $links = array_map(fn (array $l): array => ['url' => $l['url'], 'show' => $l['show'] ?? null, 'alone' => (bool) $l['alone'], 'quiet' => (bool) $l['quiet']], array_values($said['links']));

        return response()->json(['links' => (object) $embeds->whileWriting($links, $writer, $request->boolean('page'))]);
    }

    /** "Never show cards from this site", in a post's menu. For the whole site, so it takes a moderator of the whole site. */
    public function never(Request $request, Sites $sites): RedirectResponse
    {
        $me = $request->user();
        abort_unless($me instanceof User && $me->can('moderate.posts'), 403);
        $site = Sites::named((string) $request->string('site'));
        abort_if($site === null, 422);
        $sites->add($me, $site);

        return back()->with('status', __('forumwright::embeds.never_done', ['site' => $site]));
    }
}
