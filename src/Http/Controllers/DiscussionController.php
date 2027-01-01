<?php

namespace Forumwright\Http\Controllers;

use Forumwright\Activity\Numbers;
use Forumwright\Activity\Pulse;
use Forumwright\Content\RichText;
use Forumwright\Errors\NotHere;
use Forumwright\Forum\PostAccess;
use Forumwright\Forum\TagAccess;
use Forumwright\Groups\Posting;
use Forumwright\Http\Controllers\Concerns\ShowsThreads;
use Forumwright\Members\Mutes;
use Forumwright\Models\Post;
use Forumwright\Models\PostImage;
use Forumwright\Models\Tag;
use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Forumwright\View\Names;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The open forum: discussions filed under tags, shown as a feed of cards (or a compact list), Latest / Top /
 * Unanswered / Following. A discussion's main tag decides who can see it; the page costs the same queries
 * for 1 or 20 discussions.
 */
final class DiscussionController extends Controller
{
    use ShowsThreads;

    private const PER_PAGE = 20;

    /**
     * A tag's newest discussions as a JSON Feed (jsonfeed.org), for feed readers and for every Forumwright admin's
     * dashboard news (the community's Announcements tag). Only tags a guest can read.
     */
    public function feed(string $tag, TagAccess $tags, Settings $settings): JsonResponse
    {
        $t = Tag::query()->where('slug', $tag)->firstOrFail();
        abort_unless($tags->canView(null, $t), 404);
        // Its main tag decides who can read a discussion: this one may be only a second label on a closed one.
        $posts = Post::query()->with('author')->whereNull('hidden_at')->whereNull('group_id')->whereIn('main_tag_id', $tags->visible(null)->keys()->all())
            ->whereIn('id', DB::table('post_tag')->where('tag_id', $t->id)->select('post_id'))
            ->latest()->latest('id')->limit(10)->get();
        $site = (string) $settings->get('site.name', config('app.name'));

        return response()->json([
            'version' => 'https://jsonfeed.org/version/1.1',
            'title' => $site.': '.$t->name,
            'home_page_url' => route('forumwright.tags.show', $t->slug),
            'feed_url' => route('forumwright.tags.feed', $t->slug),
            'items' => $posts->map(fn (Post $p) => [
                'id' => $p->url(),
                'url' => $p->url(),
                'title' => (string) $p->title,
                'summary' => Str::limit(RichText::plain($p->body), 280, '…', preserveWords: true),
                'date_published' => $p->created_at?->toIso8601String(),
                'authors' => [['name' => $p->author->display_name ?? '']],
            ])->values()->all(),
        ], 200, ['Content-Type' => 'application/feed+json', 'Cache-Control' => 'public, max-age=600'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function index(Request $request, TagAccess $tags, Settings $settings, ?Tag $tag = null): View
    {
        $viewer = $request->user() instanceof User ? $request->user() : null;
        $visible = $tags->visible($viewer);
        if ($tag !== null) {
            $visible->has($tag->id) ?: NotHere::say(Tag::class, $tag->slug);
        }
        $sort = in_array($request->query('sort'), ['latest', 'top', 'unanswered', 'following'], true) ? (string) $request->query('sort') : 'latest';
        if ($sort === 'following' && $viewer === null) {
            $sort = 'latest';
        }
        $view = $request->query('view') === 'list' ? 'list' : 'cards';
        $followed = $viewer ? DB::table('tag_follows')->where('user_id', $viewer->id)->pluck('tag_id')->map(fn ($id) => (int) $id)->all() : [];

        // Only discussions whose MAIN tag the viewer may see; a tag page also shows those of every tag below it.
        $filter = $tag === null ? null : $visible->filter(fn (Tag $t) => $t->id === $tag->id || in_array($tag->id, array_column($tags->up($t), 'id'), true))->keys()->all();
        $posts = Post::query()->whereNull('group_id')->whereNull('hidden_at')
            ->whereIn('main_tag_id', $visible->keys()->all())
            ->when($filter !== null, fn (Builder $q) => $q->filedUnder($filter ?? []))
            ->when($sort === 'following', fn (Builder $q) => $q->filedUnder($followed))
            ->when($sort === 'unanswered', fn (Builder $q) => $q->where('replies_count', 0))
            ->tap(fn (Builder $q) => app(Mutes::class)->hidePosts($q, $viewer))
            ->when($sort === 'top', fn (Builder $q) => $q->where('created_at', '>=', now()->subMonth())->orderByDesc('score'))
            ->when($sort !== 'top', fn (Builder $q) => $q->orderByDesc('pinned')->orderByDesc('last_reply_at'))
            ->orderByDesc('id')
            ->with(['author:id,handle,display_name,avatar_path,trust_level', 'images', 'tags', 'prefix'])
            ->paginate(self::PER_PAGE)->withQueryString();
        $posts->getCollection()->each(fn (Post $p) => $p->setRelation('tags', $p->tags->filter(fn (Tag $t) => $visible->has($t->id))->values()));

        app(Names::class)->expect($posts->pluck('author'));

        // Live now, Waiting for an answer and the ring: from every discussion the viewer may see (not only this tag's).
        $pulse = app(Pulse::class);
        $base = Post::query()->whereNull('group_id')->whereNull('hidden_at')
            ->whereIn('main_tag_id', $visible->keys()->all() ?: [0]);
        app(Mutes::class)->hidePosts($base, $viewer);
        $live = $pulse->live($base);
        // Muted words: a live thread, a waiting one or the busiest of the day that mentions one isn't shown to them.
        $mutes = app(Mutes::class);
        $live['posts'] = $live['posts']->reject(fn (Post $p) => $mutes->wordIn($viewer, $p->title) !== null)->values();
        $quiet = $live['posts']->isEmpty() ? $pulse->quiet($base) : null;
        if ($quiet !== null && $quiet['post'] !== null && $mutes->wordIn($viewer, $quiet['post']->title) !== null) {
            $quiet['post'] = null;
        }

        $byMain = $this->byMainTag($visible);

        // On the front page the list keeps its links on '/'; the plain list is one page wherever it's shown.
        $onFront = $tag === null && $request->routeIs('forumwright.home');
        $front = $tag === null && HomeController::front($settings) === 'discussions';

        // Where the discussions are the front page, everybody reads the owner's words there, and a member is greeted, as the feed does it.
        $greets = $onFront || $front;
        $welcome = $viewer !== null && $greets;

        return view('forumwright::discussions.index', [
            'siteName' => (string) $settings->get('site.name', config('app.name')),
            'greets' => $greets, 'welcome' => $welcome,
            'numbers' => $welcome ? app(Numbers::class)->for($viewer) : null,
            'base' => $tag ? $tag->url() : route($onFront ? 'forumwright.home' : 'forumwright.discussions'),
            'canonical' => $tag ? $tag->url() : route($front ? 'forumwright.home' : 'forumwright.discussions'),
            'tag' => $tag, 'above' => $tag === null ? [] : $tags->above($viewer, $tag), 'tags' => $visible, 'posts' => $posts, 'sort' => $sort, 'view' => $view,
            'followed' => $followed, 'viewer' => $viewer,
            'repliers' => self::repliers($posts->getCollection()),
            'voted' => GroupController::voted($viewer, 'post', $posts->pluck('id')->all()),
            'canStart' => $viewer !== null && $visible->contains(fn (Tag $t) => $tags->canStart($viewer, $t)),
            'live' => $live,
            'quiet' => $quiet,
            'waiting' => $pulse->waiting($base)->reject(fn (Post $p) => $mutes->wordIn($viewer, $p->title) !== null)->values(),
            'sidebarPosts' => $base,
            'ring' => $this->ring($visible, $tag, $byMain, $tags), 'counts' => $this->counts($visible, $byMain, $tags),
        ]);
    }

    public function show(Request $request, string $post, PostAccess $access, TagAccess $tags): View|RedirectResponse
    {
        $p = Post::query()->whereNull('group_id')->with(['author:id,handle,display_name,avatar_path,trust_level,created_at', 'images', 'tags', 'prefix'])
            ->findOrFail((int) strtok($post, '-'));
        $main = $p->primaryTag();
        $viewer = $request->user() instanceof User ? $request->user() : null;
        $p->setRelation('tags', $p->tags->filter(fn (Tag $t) => $t->id === $main?->id || $tags->canView($viewer, $t))->values());
        $similar = $main === null ? collect() : Post::query()->whereNull('group_id')->whereNull('hidden_at')->where('id', '!=', $p->id)
            ->where('main_tag_id', $main->id)
            ->orderByDesc('score')->orderByDesc('id')->limit(5)->get(['id', 'title', 'body', 'replies_count', 'group_id']);

        return $this->threadPage($request, $p, $access, [
            'tag' => $main, 'tags' => $p->tags, 'similar' => $similar,
            'above' => $main === null ? [] : $tags->above($viewer, $main),
            // Search engines see it only when a guest could (its main tag is open to everyone).
            'isPublic' => $main !== null && $tags->canView(null, $main),
        ]);
    }

    public function reply(Request $request, int $post, Posting $posting): RedirectResponse
    {
        return $this->replyTo($request, $this->find($post), $posting);
    }

    public function act(Request $request, int $post, Posting $posting): RedirectResponse
    {
        return $this->actOn($request, $this->find($post), $posting);
    }

    public function image(Request $request, int $image, PostAccess $access, TagAccess $tags): StreamedResponse
    {
        $img = PostImage::query()->findOrFail($image);
        $p = $this->find($img->post_id);
        $main = $p->primaryTag();

        return $this->picture($request, $p, $img, $access, $main === null || ! $tags->canView(null, $main));
    }

    /** Follow or stop following a tag (a plain form, so it works without JavaScript). */
    public function follow(Request $request, Tag $tag, TagAccess $tags): RedirectResponse
    {
        $me = $this->signedIn($request);
        $tags->canView($me, $tag) ?: NotHere::say(Tag::class, $tag->slug);
        $key = ['user_id' => $me->id, 'tag_id' => $tag->id];
        if (DB::table('tag_follows')->where($key)->exists()) {
            DB::table('tag_follows')->where($key)->delete();
        } else {
            DB::table('tag_follows')->insert($key + ['created_at' => now()]);
        }

        return back();
    }

    /**
     * Who replied to each discussion, newest first: up to three people to show and how many there are, for the
     * whole page in two queries.
     *
     * @param  Collection<int, Post>  $posts
     * @return array<int, array{people: Collection<int, User>, count: int}>
     */
    public static function repliers(Collection $posts): array
    {
        $ids = $posts->filter(fn (Post $p) => $p->replies_count > 0)->pluck('id')->all();
        if ($ids === []) {
            return [];
        }
        $rows = DB::table('replies')->whereIn('post_id', $ids)->whereNull('hidden_at')->whereNotNull('user_id')
            ->groupBy('post_id', 'user_id')->selectRaw('post_id, user_id, max(id) as last')->get();
        $byPost = $rows->groupBy('post_id')->map(fn (Collection $r) => $r->sortByDesc('last')->values());
        $users = User::query()->whereIn('id', $byPost->flatMap(fn (Collection $r) => $r->take(3)->pluck('user_id'))->unique()->all())
            ->get(['id', 'handle', 'display_name', 'avatar_path'])->keyBy('id');
        $out = [];
        foreach ($byPost as $postId => $r) {
            $out[(int) $postId] = ['people' => $r->take(3)->map(fn ($row) => $users[$row->user_id] ?? null)->filter()->values(), 'count' => $r->count()];
        }

        return $out;
    }

    private function find(int $id): Post
    {
        return Post::query()->whereNull('group_id')->with('tags')->findOrFail($id);
    }

    /**
     * How many discussions have each tag as their main one, of those the viewer may see. One query.
     *
     * @param  Collection<int, Tag>  $visible
     * @return array<int, int> tag id => discussions
     */
    private function byMainTag(Collection $visible): array
    {
        return DB::table('posts')->whereNull('group_id')->whereNull('hidden_at')->whereIn('main_tag_id', $visible->keys()->all() ?: [0])
            ->groupBy('main_tag_id')->selectRaw('main_tag_id, count(*) as n')->pluck('n', 'main_tag_id')->map(fn ($n) => (int) $n)->all();
    }

    /**
     * The number beside each tag: its discussions and those of every tag below it, each counted once, by its main tag. Not
     * Tag::$discussions_count: that has the ones carrying a tag as an extra too, also those closed to who's looking.
     *
     * @param  Collection<int, Tag>  $visible
     * @param  array<int, int>  $byMain
     * @return array<int, int> tag id => discussions
     */
    private function counts(Collection $visible, array $byMain, TagAccess $tags): array
    {
        $sum = array_fill_keys($visible->keys()->all(), 0);
        foreach ($byMain as $id => $n) {
            $t = $visible->get($id);
            foreach ($t === null ? [] : [$t, ...$tags->up($t)] as $up) {
                $sum[$up->id] = ($sum[$up->id] ?? 0) + $n;
            }
        }

        return $sum;
    }

    /**
     * The hero's ring: discussions by tag, in each tag's colour (on a tag page, the tag and those directly inside it; elsewhere
     * the top-level tags; what's further down counts with them). The four biggest, then "Other tags".
     *
     * @param  Collection<int, Tag>  $visible
     * @param  array<int, int>  $byMain
     * @return array{segments: list<array{0: string, 1: int, 2: string}>, total: int}
     */
    private function ring(Collection $visible, ?Tag $tag, array $byMain, TagAccess $tags): array
    {
        $by = [];
        foreach ($byMain as $id => $n) {
            $key = $visible->get($id);
            if ($key === null) {
                continue;
            }
            $in = $tag === null || $id === $tag->id;
            foreach ($id === $tag?->id ? [] : $tags->up($key) as $up) {
                if ($up->id === $tag?->id) {
                    $in = true;
                    break;
                }
                $key = $visible->get($up->id) ?? $key; // a closed one in between isn't named
            }
            if ($in) {
                $by[$key->id] = ['tag' => $key, 'n' => ($by[$key->id]['n'] ?? 0) + $n];
            }
        }
        $place = $visible->keys()->flip(); // as many as another: in the order of the tags, not in whichever the database gives
        usort($by, fn ($a, $b) => [$b['n'], $place[$a['tag']->id]] <=> [$a['n'], $place[$b['tag']->id]]);
        $segments = array_map(fn ($x) => [$x['tag']->name, $x['n'], $x['tag']->color], array_slice($by, 0, 4));
        $rest = array_sum(array_map(fn ($x) => $x['n'], array_slice($by, 4)));
        if ($rest > 0) {
            $segments[] = [__('forumwright::activity.others'), $rest, '#94a3b8'];
        }

        return ['segments' => $segments, 'total' => array_sum(array_map(fn ($x) => $x['n'], $by))];
    }
}
