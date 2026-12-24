<?php

namespace Forumwright\Http\Controllers;

use Forumwright\Forum\PostAccess;
use Forumwright\Forum\TagAccess;
use Forumwright\Forum\Visible;
use Forumwright\Groups\GroupAccess;
use Forumwright\Helper\Shown;
use Forumwright\Links\LinkPreviews;
use Forumwright\Live\PulseExtras;
use Forumwright\Messaging\Messenger;
use Forumwright\Models\Group;
use Forumwright\Models\Post;
use Forumwright\Models\Reply;
use Forumwright\Models\User;
use Forumwright\Moderation\ModQueue;
use Forumwright\Notifications\Notifier;
use Forumwright\Reactions\Reactions;
use Forumwright\View\Names;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;

/**
 * Live updates, one small request for everything on the page: the bell and message counts, new replies in the
 * thread being read, new posts in the list being read. Works on any host (the page asks every so often); where
 * the host runs a WebSocket server, a push only says "ask now", so what anyone sees is always decided here.
 */
final class LiveController extends Controller
{
    public function pulse(Request $request, Notifier $notifier, Messenger $messenger, PostAccess $posts, GroupAccess $groups, TagAccess $tags, Visible $visible, PulseExtras $extras): JsonResponse
    {
        $viewer = $request->user() instanceof User ? $request->user() : null;
        $out = [];
        if ($viewer !== null && $viewer->hasVerifiedEmail()) {
            $out['bell'] = $notifier->unreadCount($viewer);
            $out['messages'] = $messenger->unreadCount($viewer);
        }
        if (ModQueue::canUse($viewer)) {
            $out['mod'] = app(ModQueue::class)->count($viewer);
        }
        if (($postId = $request->integer('post')) > 0) {
            $post = Post::query()->find($postId);
            if ($post !== null && $posts->canRead($viewer, $post)) {
                $out['replies'] = Reply::query()->where('post_id', $post->id)->tap(self::arrived($request, 'after'))->whereNull('hidden_at')->count();
                $out['reactions'] = ['n' => (object) ($post->reaction_counts['n'] ?? []), 'b' => (object) ($post->reaction_counts['b'] ?? [])];
                if ($posts->canModerate($viewer, $post)) {
                    $out['waits'] = trim(view('forumwright::posts.partials.waiting', ['waits' => ModQueue::inThread($post)['waits'], 'post' => $post])->render());
                }
                $out += $extras->thread($request, $viewer, $post);
            }
        }
        $list = (string) $request->query('list', '');
        if ($list !== '' && ($since = $request->integer('since')) > 0) {
            // As light as each list allows: discussions need only the tags, a group only itself; the feed needs it all.
            $q = match (true) {
                $list === 'discussions' => Post::query()->whereNull('group_id')
                    ->whereIn('main_tag_id', $tags->visible($viewer)->keys()->all() ?: [0]),
                (bool) preg_match('/^group:(\d+)$/', $list, $m) => ($g = Group::query()->find((int) $m[1])) !== null && $groups->canView($viewer, $g)
                    ? Post::query()->where('group_id', $g->id) : null,
                $list === 'feed' => $visible->for($viewer)['posts'],
                default => null,
            };
            if ($q !== null) {
                $out['posts'] = min(99, $q->tap(self::arrived($request, 'since'))->whereNull('hidden_at')->count());
            }
        }

        return response()->json($out)->header('Cache-Control', 'no-store');
    }

    /**
     * What came after the page was made: newer ones, and any a moderator approved since (their date is then, "at").
     *
     * @return \Closure(Builder<Post>|Builder<Reply>): mixed
     */
    private static function arrived(Request $request, string $after): \Closure
    {
        $at = $request->integer('at');

        return fn (Builder $q) => $q->where(fn (Builder $q) => $q->where($q->qualifyColumn('id'), '>', $request->integer($after))
            ->when($at > 0, fn (Builder $q) => $q->orWhere($q->qualifyColumn('created_at'), '>', Carbon::createFromTimestamp($at))));
    }

    /** New replies in a thread, rendered for this reader, to slot in where they belong. */
    public function replies(Request $request, PostAccess $access): JsonResponse
    {
        $at = now()->getTimestamp();
        $viewer = $request->user() instanceof User ? $request->user() : null;
        $post = Post::query()->findOrFail($request->integer('post'));
        abort_unless($access->canRead($viewer, $post), 404);
        $replies = Reply::query()->where('post_id', $post->id)->tap(self::arrived($request, 'after'))->whereNull('hidden_at')
            ->orderBy('id')->limit(50)->with('author:id,handle,display_name,avatar_path')->get();
        $moderates = $access->canModerate($viewer, $post);
        $shared = [
            'helper' => app(Shown::class)->on($post, $viewer, $moderates, $replies, page: false),
            'post' => $post, 'viewer' => $viewer, 'children' => collect(),
            'canModerate' => $moderates, 'canPost' => $access->canReply($viewer, $post),
            'canEditOwn' => $access->canEditOwn($viewer, $post), 'canReport' => $access->canReport($viewer, $post),
            'votedReplies' => GroupController::voted($viewer, 'reply', $replies->pluck('id')->all()),
        ];
        app(Reactions::class)->prime($viewer, $replies);
        app(Names::class)->expect($replies->pluck('author'));
        app(LinkPreviews::class)->prime($replies->pluck('body'));

        return response()->json([
            'at' => $at,
            'last' => max($request->integer('after'), (int) $replies->max('id')), // never back: one approved late has an older id
            'items' => $replies->map(fn (Reply $r) => [
                'id' => $r->id, 'parent' => $r->parent_id,
                'html' => view('forumwright::posts.partials.reply', $shared + ['reply' => $r])->render(),
            ])->values(),
        ])->header('Cache-Control', 'no-store');
    }
}
