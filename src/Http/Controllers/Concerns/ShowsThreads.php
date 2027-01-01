<?php

namespace Forumwright\Http\Controllers\Concerns;

use Forumwright\Content\RichText;
use Forumwright\Errors\NotHere;
use Forumwright\Forum\PostAccess;
use Forumwright\Groups\PictureChanges;
use Forumwright\Groups\Posting;
use Forumwright\Helper\Helper;
use Forumwright\Helper\Setup;
use Forumwright\Helper\Shown;
use Forumwright\Http\Controllers\GroupController;
use Forumwright\Models\HelperLook;
use Forumwright\Models\Post;
use Forumwright\Models\PostImage;
use Forumwright\Models\Reply;
use Forumwright\Models\User;
use Forumwright\Moderation\BotTrap;
use Forumwright\Moderation\ModQueue;
use Forumwright\Networks\Answers;
use Forumwright\Networks\Networks;
use Forumwright\Networks\Outsiders;
use Forumwright\Reactions\Reactions;
use Forumwright\Support\Drafts;
use Forumwright\View\Names;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A thread page and its plain-form actions, the same for a group thread and a discussion. The caller finds
 * the post (and checks it belongs where the address says); everything after that is shared.
 */
trait ShowsThreads
{
    private const REPLIES_PER_PAGE = 50;

    /** @param array<string, mixed> $extra */
    protected function threadPage(Request $request, Post $p, PostAccess $access, array $extra = []): View|RedirectResponse
    {
        $viewer = $request->user() instanceof User ? $request->user() : null;
        if (! $access->canView($viewer, $p)) {
            NotHere::say(Post::class, $p->id);
        }
        $canModerate = $access->canModerate($viewer, $p);
        // A held post is seen by its author (marked "waiting for a moderator") and moderators only.
        $isAuthor = $viewer !== null && $viewer->id === $p->user_id;
        if ($p->hidden_at !== null && ! $canModerate && $p->hidden_reason !== 'deleted by author' && ! ($p->hidden_reason === ModQueue::HELD && $isAuthor)) {
            NotHere::say(Post::class, $p->id);
        }
        // One address per post: a missing, old or mistyped slug goes to the right one (keeps search ranking in one place).
        $given = (string) $request->route('post');
        if ($given !== $p->id.'-'.$p->slug()) {
            return redirect()->to($p->url().($request->getQueryString() ? '?'.$request->getQueryString() : ''), 301);
        }

        return view('forumwright::posts.show', $extra + ['group' => null, 'tag' => null, 'above' => [], 'tags' => collect(), 'similar' => collect(), 'isPublic' => true, 'isMember' => true, 'post' => $p]
            + $this->threadData($request, $p, $access, $viewer, $canModerate));
    }

    /**
     * A thread's replies, best answer and votes, for its page and for a course lesson's questions.
     *
     * @return array<string, mixed>
     */
    protected function threadData(Request $request, Post $p, PostAccess $access, ?User $viewer, bool $canModerate): array
    {
        $sort = in_array($request->query('sort'), ['best', 'oldest', 'newest'], true) ? (string) $request->query('sort') : 'best';
        // Top-level replies, then all their children in one query: the whole page is a fixed set of queries.
        // Replies nobody has approved yet: only their author and moderators see them (others see nothing, not a placeholder).
        $notHeld = fn ($q) => $canModerate ? $q : $q->where(fn ($q) => $q->whereNull('held_at')->when($viewer, fn ($q) => $q->orWhere('user_id', $viewer->id)));
        // ?from=discord: only what came from there, or (here) only what members wrote. A flat list: the rest isn't on the page.
        $from = $request->query('from') === 'here' || isset(Networks::ALL[(string) $request->string('from')]) ? (string) $request->string('from') : '';
        $only = fn ($q) => $from === '' ? $q->whereNull('parent_id') : ($from === 'here' ? $q->whereNull('via') : $q->where('via', $from));
        $top = Reply::query()->where('post_id', $p->id)->tap($only)->tap($notHeld)
            ->when($sort === 'best', fn ($q) => $q->orderByDesc('score')->orderBy('created_at')->orderBy('id'))
            ->when($sort === 'oldest', fn ($q) => $q->orderBy('created_at')->orderBy('id'))
            ->when($sort === 'newest', fn ($q) => $q->orderByDesc('created_at')->orderByDesc('id'))
            ->with('author:id,handle,display_name,avatar_path,trust_level')
            ->paginate(self::REPLIES_PER_PAGE, ['*'], 'page', $from === '' ? $this->pageOf($request, $p, $sort, $notHeld) : null)->withQueryString();
        $children = $from !== '' ? collect() : Reply::query()->where('post_id', $p->id)->whereIn('parent_id', $top->pluck('id')->all())->tap($notHeld)->orderBy('created_at')->orderBy('id')
            ->with('author:id,handle,display_name,avatar_path,trust_level')->get()->groupBy('parent_id');
        $solved = $p->solved_reply_id ? Reply::query()->with('author:id,handle,display_name,avatar_path,trust_level')->find($p->solved_reply_id) : null;
        $shown = [...$top->items(), ...$children->flatten()->all()];
        app(Reactions::class)->prime($viewer, [$p, ...$shown]);
        app(Names::class)->expect(array_map(fn (Post|Reply $x) => $x->author, array_filter([$p, $solved, ...$shown])));
        $ids = $top->pluck('id')->merge($children->flatten()->pluck('id'))->all();

        $canPost = $access->canReply($viewer, $p);
        $networks = app(Networks::class);
        $goes = $asking = [];
        if ($canPost && $viewer !== null && $p->locked_at === null) {
            $goes = $networks->choices($viewer, null, $p);
            $asking = $goes === [] ? [] : array_values(array_intersect(array_column($goes, 'key'), app(Answers::class)->open($viewer)));
        }

        $waits = $canModerate ? ModQueue::inThread($p) : null; // for them the newest reply's number comes along

        return [
            'helper' => app(Shown::class)->on($p, $viewer, $canModerate, $solved === null ? $shown : [...$shown, $solved]),
            'outside' => $networks->around($p, $shown), 'from' => $from, 'goes' => $goes,
            'asking' => $asking,
            'someone' => $request->integer('person') > 0 ? app(Outsiders::class)->card($request->integer('person'), $viewer) : null,
            'shown' => [$p, ...$shown], 'top' => $top, 'children' => $children, 'solved' => $solved, 'sort' => $sort,
            'viewer' => $viewer, 'canModerate' => $canModerate, 'canPost' => $canPost, 'waits' => $waits['waits'] ?? null,
            'canEditOwn' => $access->canEditOwn($viewer, $p), 'canReport' => $access->canReport($viewer, $p),
            'votedPost' => GroupController::voted($viewer, 'post', [$p->id])[$p->id] ?? false,
            'votedReplies' => GroupController::voted($viewer, 'reply', $ids),
            'lastReplyId' => $waits['last'] ?? (int) Reply::query()->where('post_id', $p->id)->max('id'),
        ];
    }

    /** A shared link to one reply (?reply=128#r128) opens the page of the thread that reply is on; null: whatever ?page says. */
    private function pageOf(Request $request, Post $p, string $sort, \Closure $notHeld): ?int
    {
        $id = $request->integer('reply');
        if ($id < 1 || $request->has('page')) {
            return null;
        }
        $r = Reply::query()->where('post_id', $p->id)->find($id, ['id', 'parent_id', 'score', 'created_at']);
        $top = $r?->parent_id !== null ? Reply::query()->find($r->parent_id, ['id', 'parent_id', 'score', 'created_at']) : $r;
        if ($top === null) {
            return null;
        }
        // Replies go by date, then id (one a moderator approved later than it was written counts from then).
        $side = fn ($q, string $op) => $q->where(fn ($q) => $q->where('created_at', $op, $top->created_at)->orWhere(fn ($q) => $q->where('created_at', $top->created_at)->where('id', $op, $top->id)));
        $before = Reply::query()->where('post_id', $p->id)->whereNull('parent_id')->tap($notHeld)
            ->when($sort === 'best', fn ($q) => $q->where(fn ($q) => $q->where('score', '>', $top->score)->orWhere(fn ($q) => $side($q->where('score', $top->score), '<'))))
            ->when($sort === 'oldest', fn ($q) => $side($q, '<'))
            ->when($sort === 'newest', fn ($q) => $side($q, '>'))->count();

        return intdiv($before, self::REPLIES_PER_PAGE) + 1;
    }

    /** The address they're sent back to has the title in it: a post closed to them answers like one that isn't there. */
    private function known(Request $request, Post $p): User
    {
        $me = $this->signedIn($request);
        if (! app(PostAccess::class)->knows($me, $p)) {
            NotHere::say(Post::class, $p->id);
        }

        return $me;
    }

    protected function replyTo(Request $request, Post $p, Posting $posting): RedirectResponse
    {
        $this->known($request, $p);
        $data = $request->validate(['body' => ['required', 'string', 'max:'.(Posting::MAX_BODY * 2)], 'parent_id' => ['nullable', 'integer'], 'quote' => ['nullable', 'string', 'max:4000']]);
        $body = empty($data['quote']) ? $data['body'] : RichText::quoting($data['quote'], $data['body']);
        if (! BotTrap::passes($request->input('website'), $request->input('fw_t'))) {
            return back()->withErrors(['body' => __('forumwright::auth.try_again')])->withInput();
        }
        if (Drafts::has($request->input('fw_draft'))) {
            return redirect()->to($p->url()); // sent twice: the answer to the first one got lost
        }
        try {
            $me = $this->signedIn($request);
            $reply = $posting->reply($me, $p, $body, isset($data['parent_id']) ? (int) $data['parent_id'] : null, app(Networks::class)->decided($me, (array) $request->input('offered'), (array) $request->input('goes'), answering: true));
        } catch (AuthorizationException $e) {
            return back()->withErrors(['body' => $e->getMessage() ?: __('forumwright::groups.cannot_post')])->withInput();
        }

        Drafts::arrived($request->input('fw_draft'));

        return redirect()->to($p->url().'#r'.$reply->id);
    }

    /** Pin, lock, hide, unhide, best answer, delete own, report: plain forms, so they work without JavaScript. */
    protected function actOn(Request $request, Post $p, Posting $posting): RedirectResponse
    {
        $me = $this->known($request, $p);
        $replyId = $request->integer('reply') ?: null;
        $reply = $replyId ? Reply::query()->where('post_id', $p->id)->findOrFail($replyId) : null;
        $target = $reply ?? $p;
        if (str_starts_with((string) $request->input('do'), 'ai-')) {
            return $this->actOnHelper($request, $me, $p, $reply);
        }
        $list = $p->isDiscussion() ? route('forumwright.discussions') : route('forumwright.groups.show', (string) $p->group()->value('slug'));
        try {
            match ((string) $request->input('do')) {
                'pin' => $posting->pin($me, $p, true),
                'unpin' => $posting->pin($me, $p, false),
                'lock' => $posting->lock($me, $p, true),
                'unlock' => $posting->lock($me, $p, false),
                'hide' => $posting->hide($me, $target, trim((string) $request->input('reason')) ?: __('forumwright::groups.hidden_default')),
                'unhide' => $posting->hide($me, $target, null),
                'solve' => $posting->markSolved($me, $p, $reply),
                'unsolve' => $posting->markSolved($me, $p, null),
                'delete' => $posting->deleteOwn($me, $target),
                'edit' => $posting->edit($me, $target, (string) $request->input('body'), $request->has('title') ? (string) $request->input('title') : null,
                    $request->has('prefix') ? ((string) $request->input('prefix') === '' ? null : $request->integer('prefix')) : false,
                    $request->has('tag') ? $this->tagsPicked($request, $p) : null,
                    $reply === null ? PictureChanges::from($request) : null),
                'purge' => $posting->purge($me, $target),
                'report' => $posting->report($me, $target, (string) $request->input('reason', 'other')),
                default => abort(400),
            };
        } catch (AuthorizationException) {
            NotHere::orRefused($me, $p);
        } catch (ValidationException $e) {
            // A browser can't be handed its files back: the form says so.
            return back()->withErrors($e->errors())->withInput()->with('pictures_again', $request->hasFile('photos'));
        }
        if ($request->input('do') === 'edit') {
            Drafts::arrived($request->input('fw_draft'));
        }
        $done = $request->input('do') === 'report' ? __('forumwright::messages.reported') : __('forumwright::ui.saved');
        if ($request->input('do') === 'purge') {
            return redirect()->to($reply ? $p->url() : $list)->with('status', __('forumwright::groups.purged'));
        }

        return redirect()->to($p->url().($reply ? '#r'.$reply->id : ''))->with('status', $done);
    }

    /** The AI helper's buttons: what its reader says, and what staff decide. It checks itself who may. */
    private function actOnHelper(Request $request, User $me, Post $p, ?Reply $reply): RedirectResponse
    {
        $helper = app(Helper::class);
        $name = ['helper' => app(Setup::class)->name()];
        $do = (string) $request->input('do');
        $look = $request->integer('look') > 0 ? HelperLook::query()->where('post_id', $p->id)->findOrFail($request->integer('look')) : null;
        $at = $reply !== null ? '#r'.$reply->id : '';
        $status = null;
        try {
            if ($do === 'ai-said' && $reply !== null) {
                $helper->said($me, $reply, (string) $request->input('said'));
            } elseif ($do === 'ai-quiet' || $do === 'ai-back') {
                $helper->quiet($me, $p, $do === 'ai-quiet');
                $status = __('forumwright::ui.saved');
            } elseif ($do === 'ai-take' && $look !== null) {
                $status = $helper->take($me, $look) ? __('forumwright::helper.taken', $name) : __('forumwright::helper.taken_already');
            } elseif ($do === 'ai-discard' && $look !== null) {
                $helper->discard($me, $look);
                $status = __('forumwright::helper.discarded');
            } elseif ($do === 'ai-post' && $look !== null) {
                $posted = $helper->approve($me, $look, $request->has('body') ? (string) $request->input('body') : null);
                Drafts::arrived($request->input('fw_draft'));
                $at = $posted === null ? '' : '#r'.$posted->id;
                $status = __('forumwright::helper.'.($posted === null ? 'too_late' : 'posted'));
            } else {
                abort(400);
            }
        } catch (AuthorizationException) {
            NotHere::orRefused($me, $p);
        }

        return redirect()->to($p->url().$at)->with('status', $status);
    }

    /**
     * The main tag first. Left as the form showed it, it stays what it is now: a tag being deleted may have moved it meanwhile.
     *
     * @return list<int>
     */
    private function tagsPicked(Request $request, Post $p): array
    {
        $main = $request->integer('tag');

        return [$main === $request->integer('tag_was') ? (int) $p->main_tag_id : $main, ...array_map(intval(...), array_filter(array_values((array) $request->input('tags')), is_scalar(...)))];
    }

    /** A post's picture, for whoever can see the post (its place may be private, or become private later: so a day at most, wherever it's kept). */
    protected function picture(Request $request, Post $post, PostImage $img, PostAccess $access, bool $private): StreamedResponse
    {
        abort_unless($access->canView($request->user() instanceof User ? $request->user() : null, $post) && $post->hidden_at === null, 404);
        abort_unless(Storage::disk('local')->exists($img->path), 404);

        return Storage::disk('local')->response($img->path, null, [
            'Cache-Control' => $private ? 'private, max-age=86400' : 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    protected function signedIn(Request $request): User
    {
        $me = $request->user();
        abort_unless($me instanceof User, 403);

        return $me;
    }
}
