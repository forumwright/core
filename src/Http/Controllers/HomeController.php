<?php

namespace Forumwright\Http\Controllers;

use Forumwright\Activity\Numbers;
use Forumwright\Activity\Pulse;
use Forumwright\Door\Door;
use Forumwright\Forum\TagAccess;
use Forumwright\Forum\Visible;
use Forumwright\Groups\GroupAccess;
use Forumwright\Members\Connections;
use Forumwright\Members\Mutes;
use Forumwright\Models\Group;
use Forumwright\Models\Post;
use Forumwright\Models\User;
use Forumwright\Pages\Pages;
use Forumwright\Reactions\Reactions;
use Forumwright\Settings\Settings;
use Forumwright\View\Names;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The forum's front page: what's happening across every group the viewer can see (Hot, New, Top this week),
 * with their groups, popular groups and the newest members beside it. Same query count for 1 or 20 posts.
 */
final class HomeController extends Controller
{
    private const PER_PAGE = 20;

    /** The front page: the discussions list by default, the feed, or a page someone built (Site settings). */
    public function __invoke(Request $request, Settings $settings, GroupAccess $access, TagAccess $tags, DiscussionController $discussions): View
    {
        if (app(Door::class)->outside()) { // the shop window of a closed community
            return app(PageController::class)->home(null) ?? abort(404);
        }
        $front = self::front($settings);
        $built = $front === 'page' ? app(PageController::class)->home($request->user() instanceof User ? $request->user() : null) : null;

        return $built ?? ($front === 'feed'
            ? $this->feed($request, $settings, $access, $tags)
            : $discussions->index($request, $tags, $settings));
    }

    /** What '/' shows: 'discussions' (the default), 'feed', or 'page' once a built home page is live (members may still get discussions). */
    public static function front(Settings $settings): string
    {
        return match ($settings->get('site.home', 'discussions')) {
            'feed' => 'feed',
            'page' => ((array) $settings->get(Pages::INDEX, []))['home'] ?? null ? 'page' : 'discussions',
            default => 'discussions',
        };
    }

    /** Groups and discussions together, hottest first: the front page or /feed. */
    public function feed(Request $request, Settings $settings, GroupAccess $access, TagAccess $tags): View
    {
        $pulse = app(Pulse::class);
        $viewer = $request->user() instanceof User ? $request->user() : null;
        $sort = in_array($request->query('sort'), ['hot', 'new', 'top', 'friends'], true) ? (string) $request->query('sort') : 'hot';
        // "Friends": what the people they're connected with posted, newest first (members only, when connections are on).
        $connections = app(Connections::class);
        $friendsTab = $viewer !== null && $connections->enabled() && $connections->askable()->isNotEmpty();
        if ($sort === 'friends' && ! $friendsTab) {
            $sort = 'hot';
        }

        // Candidate groups: every public group, plus the private ones the viewer belongs to.
        // Everything the viewer may see: the feed, Live now, Waiting for an answer and the week's ring all start here.
        $seen = app(Visible::class)->for($viewer);
        $memberOf = $seen['memberOf'];
        $visible = $seen['groups'];
        $visibleTags = $seen['tags'];
        $base = $seen['posts'];
        $posts = (clone $base)
            ->when($sort === 'top', fn ($q) => $q->where('created_at', '>=', now()->subWeek())->orderByDesc('score'))
            ->when($sort === 'hot', fn ($q) => $q->orderByDesc('hot_rank'))
            ->when($sort === 'friends', fn ($q) => $q->whereIn('user_id', $connections->connectedIds($viewer) ?: [0]))
            ->when(in_array($sort, ['new', 'friends'], true), fn ($q) => $q->orderByDesc('created_at'))
            ->orderByDesc('id')
            ->with(['author:id,handle,display_name,avatar_path,trust_level', 'images', 'tags', 'prefix'])
            ->paginate(self::PER_PAGE)->withQueryString();
        $posts->getCollection()->each(function (Post $p) use ($visible, $visibleTags) {
            $p->setRelation('group', $p->group_id === null ? null : $visible[$p->group_id]);
            $p->setRelation('tags', $p->tags->filter(fn ($t) => in_array($t->id, $visibleTags, true))->values());
        });

        $yours = $visible->filter(fn (Group $g) => in_array($g->id, $memberOf, true))->values()->take(8);
        $popular = $visible->reject(fn (Group $g) => in_array($g->id, $memberOf, true) || $g->isPrivate())->values()->take(5);

        $live = $pulse->live($base);
        // Muted words: a live thread, a waiting one or the busiest of the day that mentions one isn't shown to them.
        $mutes = app(Mutes::class);
        $live['posts'] = $live['posts']->reject(fn (Post $p) => $mutes->wordIn($viewer, $p->title) !== null)->values();
        $quiet = $live['posts']->isEmpty() ? $pulse->quiet($base) : null;
        if ($quiet !== null && $quiet['post'] !== null && $mutes->wordIn($viewer, $quiet['post']->title) !== null) {
            $quiet['post'] = null;
        }

        app(Reactions::class)->prime($viewer, $posts->items());
        app(Names::class)->expect($posts->pluck('author'));

        return view('forumwright::home', [
            'canonical' => route(self::front($settings) === 'feed' ? 'forumwright.home' : 'forumwright.feed'),
            'siteName' => (string) $settings->get('site.name', config('app.name')),
            'tagline' => (string) $settings->get('site.tagline', ''),
            'viewer' => $viewer,
            'posts' => $posts,
            'sort' => $sort,
            'friendsTab' => $friendsTab ? $connections->word() : null,
            'voted' => GroupController::voted($viewer, 'post', $posts->pluck('id')->all()),
            'repliers' => DiscussionController::repliers($posts->getCollection()->filter(fn (Post $p) => $p->isDiscussion())),
            'yours' => $yours,
            'popular' => $popular,
            'groupCount' => $visible->count(),
            'tagCount' => count($visibleTags),
            'members' => User::query()->active()->people()->fromHere()->arrived()->latest('id')->limit(6)
                ->get(['id', 'handle', 'display_name', 'avatar_path', 'followers_count']),
            'numbers' => app(Numbers::class)->for($viewer),
            'live' => $live,
            'quiet' => $quiet,
            'waiting' => $pulse->waiting($base)->reject(fn (Post $p) => $mutes->wordIn($viewer, $p->title) !== null)->values(),
            'sidebarPosts' => $base,
            'week' => [
                'discussions' => (clone $base)->whereNull('group_id')->where('created_at', '>=', now()->subWeek())->count(),
                'groupPosts' => (clone $base)->whereNotNull('group_id')->where('created_at', '>=', now()->subWeek())->count(),
                'replies' => self::repliesThisWeek((clone $base)->select('posts.id')->toBase()),
            ],
            'canCreate' => $viewer?->can('group.create') === true,
            'canStart' => $viewer !== null && $tags->visible($viewer)->contains(fn ($t) => $tags->canStart($viewer, $t)),
        ]);
    }

    /** The week's replies in what this viewer may see: read once in ten minutes for everyone who may see the same. */
    private static function repliesThisWeek(Builder $visible): int
    {
        return (int) Cache::remember('forumwright:week-replies:'.hash('xxh128', $visible->toRawSql()), 600, fn (): int => DB::table('replies')
            ->whereNull('hidden_at')->where('created_at', '>=', now()->subWeek())->whereIn('post_id', $visible)->count());
    }
}
