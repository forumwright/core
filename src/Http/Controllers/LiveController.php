<?php

namespace Forumwright\Http\Controllers;

use Forumwright\Courses\Courses;
use Forumwright\Embeds\Embeds;
use Forumwright\Forum\PostAccess;
use Forumwright\Forum\TagAccess;
use Forumwright\Forum\Visible;
use Forumwright\Groups\GroupAccess;
use Forumwright\Helper\Shown;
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
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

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
        $postId = $request->integer('post');
        $list = (string) $request->query('list', '');
        $since = $request->integer('since');
        // Nearly every check finds nothing new. So first one question about what's there; is it what this page was told
        // last time, there's nothing to tell, and nobody's rights to ask about. Anything else goes the whole way, below.
        $member = $viewer !== null && $viewer->hasVerifiedEmail() ? $viewer : null;
        $parts = $extras->signs($request, $viewer, $postId, $member);
        $there = $this->there($request, $viewer, $postId, $list !== '' && $since > 0, $notifier, $messenger, $parts ?? []);
        $out = $member !== null ? ['bell' => (int) $there['bell'], 'messages' => (int) $there['messages']] : [];
        $due = $parts === null || PulseExtras::due($there);
        $sign = $parts === null ? null : self::sign($request, $viewer, $there);
        if (! $due && hash_equals((string) $sign, (string) $request->query('has', ''))) {
            return response()->json($out + ['same' => true])->header('Cache-Control', 'no-store');
        }
        if ($member !== null) {
            $out += $extras->member($request, $member, $there);
        }
        $told = true;
        if (ModQueue::canUse($viewer)) {
            $out['mod'] = app(ModQueue::class)->count($viewer);
        }
        if (ModQueue::canUse($viewer) !== $request->boolean('mod')) { // their page asks for it, nobody else's does
            $told = false;
        }
        if ($postId > 0) {
            $post = Post::query()->find($postId);
            if ($post === null || ! $posts->canRead($viewer, $post) || ! app(Courses::class)->threadOpens($viewer, $post)) {
                $told = false;
            } else {
                $out['replies'] = Reply::query()->where('post_id', $post->id)->tap(self::arrived($request, 'after'))->whereNull('hidden_at')->count();
                $out['reactions'] = ['n' => (object) ($post->reaction_counts['n'] ?? []), 'b' => (object) ($post->reaction_counts['b'] ?? [])];
                if ($posts->canModerate($viewer, $post)) {
                    $out['waits'] = trim(view('forumwright::posts.partials.waiting', ['waits' => ModQueue::inThread($post)['waits'], 'post' => $post])->render());
                }
                $out += $extras->thread($request, $viewer, $post);
            }
        }
        if ($list !== '' && $since > 0) {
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
            } else {
                $told = false;
            }
        }
        if ($told && $sign !== null) { // never for what they may not see: a change of it would say that something is there
            $out['has'] = $sign;
        }

        return response()->json($out)->header('Cache-Control', 'no-store');
    }

    /**
     * One question for everything a page shows live: the member's own two counts, and what a change of the thread or the list
     * would show in, whoever may see it. That part never leaves the server, only its signature does.
     *
     * @param  array<string, QueryBuilder>  $parts  of extensions and Pro
     * @return array<string, mixed>
     */
    private function there(Request $request, ?User $viewer, int $post, bool $list, Notifier $notifier, Messenger $messenger, array $parts): array
    {
        $ask = [];
        if ($viewer !== null && $viewer->hasVerifiedEmail()) {
            $ask = ['bell' => $notifier->unread($viewer)->selectRaw('count(*)'), 'messages' => $messenger->unread($viewer)->selectRaw('count(*)')];
        }
        if ($post > 0) {
            $replies = fn () => Reply::query()->where('post_id', $post)->tap(self::arrived($request, 'after'))->whereNull('hidden_at');
            $ask += ['replies' => $replies()->selectRaw('count(*)'), 'newest' => $replies()->selectRaw('max(id)')]
                + collect(['reaction_counts', 'hidden_at', 'group_id', 'main_tag_id'])->mapWithKeys(fn (string $c) => [$c => Post::query()->whereKey($post)->select($c)])->all();
        }
        if ($list) {
            $posts = fn () => Post::query()->tap(self::arrived($request, 'since'))->whereNull('hidden_at');
            $ask += ['posts' => $posts()->selectRaw('count(*)'), 'last' => $posts()->selectRaw('max(id)')];
        }
        if ($request->boolean('mod')) {
            $ask += ModQueue::signs();
        }
        $ask += $parts;
        if ($ask === []) {
            return [];
        }
        $q = DB::query();
        foreach ($ask as $name => $part) {
            $q->selectSub($part, $name);
        }

        return (array) $q->first();
    }

    /**
     * What the page gets to keep of that, and sends along next time. For this person and this page only, so nobody can try
     * out what's in a place they can't see.
     *
     * On purpose: for a list it covers every new post, also those they can't see, so it can change without anything new for
     * them. That says "something was posted somewhere", which the numbers of posts tell already, and never where.
     *
     * @param  array<string, mixed>  $there
     */
    private static function sign(Request $request, ?User $viewer, array $there): string
    {
        $page = array_map(fn (string $k) => (string) $request->query($k, ''), ['post', 'after', 'list', 'since', 'at', 'mod']);

        return substr(hash_hmac('sha256', json_encode([$viewer?->id, $page, array_filter($there, fn (string $k) => ! in_array($k, ['bell', 'messages'], true) && ! str_starts_with($k, PulseExtras::LATELY), ARRAY_FILTER_USE_KEY)], JSON_THROW_ON_ERROR), 'live|'.config('app.key')), 0, 32);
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
        abort_unless($access->canRead($viewer, $post) && app(Courses::class)->threadOpens($viewer, $post), 404); // a lesson's questions: for whoever may open the lesson
        $replies = Reply::query()->where('post_id', $post->id)->tap(self::arrived($request, 'after'))->whereNull('hidden_at')
            ->orderBy('id')->limit(50)->with('author:id,handle,display_name,avatar_path,trust_level')->get();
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
        app(Embeds::class)->prime($replies->pluck('body'));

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
