<?php

namespace Forumwright\Http\Controllers;

use Forumwright\Door\Door;
use Forumwright\Federation\BlueskyAnswers;
use Forumwright\Federation\BlueskyStatus;
use Forumwright\Federation\Documents;
use Forumwright\Federation\Fed;
use Forumwright\Federation\Inbox;
use Forumwright\Federation\ProcessInbox;
use Forumwright\Federation\Verifier;
use Forumwright\Forum\Visible;
use Forumwright\Groups\GoneGroups;
use Forumwright\Groups\GroupAccess;
use Forumwright\Models\Group;
use Forumwright\Models\Post;
use Forumwright\Models\Reply;
use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Forumwright\Update\Updates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;

/** The ActivityPub side of the site: discovery (WebFinger, NodeInfo), actors, notes, outboxes and inboxes. */
final class FederationController extends Controller
{
    private const MAX_INBOX = 65536;

    public function __construct(private readonly Fed $fed, private readonly Documents $docs, private readonly GroupAccess $groups) {}

    public function webfinger(Request $request): JsonResponse
    {
        abort_unless($this->fed->enabled(), 404);
        $resource = (string) $request->query('resource', '');
        $name = preg_match('/^acct:@?([^@]+)@(.+)$/i', $resource, $m) && strcasecmp($m[2], $this->fed->host()) === 0 ? $m[1] : null;
        if ($name === null && str_starts_with($resource, $this->fed->base())) {
            $owner = $this->fed->ownerOf($resource);
            $name = match ($owner[0] ?? null) {
                'user' => User::query()->whereKey($owner[1])->value('handle'),
                'group' => Group::query()->whereKey($owner[1])->value('slug'),
                'site' => $this->fed->communityName(),
                default => null,
            };
        }
        abort_if($name === null, 404);
        $user = User::query()->where('handle', $name)->first();
        if (strcasecmp($name, $this->fed->communityName()) === 0) {
            [$url, $page] = [$this->fed->siteUrl(), $this->fed->base().'/'];
        } elseif ($user !== null && $this->fed->shares($user)) {
            [$url, $page] = [$this->fed->userUrl($user), route('forumwright.profile', $user->handle)];
        } elseif (($group = Group::query()->where('slug', $name)->first()) !== null && $this->groups->canView(null, $group)) {
            [$url, $page] = [$this->fed->groupUrl($group), $group->url()];
        } else {
            abort(404);
        }

        return response()->json([
            'subject' => 'acct:'.$name.'@'.$this->fed->host(), 'aliases' => [$url, $page],
            'links' => [
                ['rel' => 'self', 'type' => Fed::CTYPE, 'href' => $url],
                ['rel' => 'http://webfinger.net/rel/profile-page', 'type' => 'text/html', 'href' => $page],
            ],
        ], 200, ['Content-Type' => 'application/jrd+json', 'Access-Control-Allow-Origin' => '*', 'Cache-Control' => 'public, max-age=3600'], JSON_UNESCAPED_SLASHES);
    }

    public function nodeinfoLinks(): JsonResponse
    {
        return response()->json(['links' => [['rel' => 'http://nodeinfo.diaspora.software/ns/schema/2.1', 'href' => $this->fed->base().'/nodeinfo/2.1']]]);
    }

    public function nodeinfo(): JsonResponse
    {
        $open = fn () => app(Visible::class)->for(null, mutes: false)['posts']->whereNull('fed_object'); // only what guests may read
        $usage = Cache::remember('fed:nodeinfo', 300, fn () => [
            'users' => [
                'total' => User::query()->active()->people()->fromHere()->arrived()->count(),
                'activeMonth' => $open()->where('created_at', '>=', now()->subMonth())->distinct()->count('user_id'),
            ],
            'localPosts' => $open()->count(),
        ]);

        return response()->json([
            'version' => '2.1',
            'software' => ['name' => 'forumwright', 'version' => Updates::roughly(), 'homepage' => 'https://forumwright.com'],
            'protocols' => ['activitypub'], 'services' => ['inbound' => [], 'outbound' => []],
            'openRegistrations' => (bool) app(Settings::class)->get('registration.open', config('forumwright.registration_open')),
            'usage' => $usage,
            'metadata' => ['nodeName' => (string) app(Settings::class)->get('site.name', config('app.name'))],
        ], 200, ['Content-Type' => 'application/json; profile="http://nodeinfo.diaspora.software/ns/schema/2.1#"']);
    }

    public function user(int $id): JsonResponse
    {
        $user = User::query()->find($id);
        // Closed: only the key, so that others still believe what we ask them to delete.
        if ($user !== null && $this->fed->shares($user) && ! app(Door::class)->closed()) {
            return $this->ap($this->docs->person($user));
        }

        return $this->ap($this->keyOnly('user', $id));
    }

    public function group(int $id): JsonResponse
    {
        $group = Group::query()->find($id);
        if ($this->fed->enabled() && $group !== null && $this->groups->canView(null, $group)) {
            return $this->ap($this->docs->group($group));
        }

        return $this->ap($this->keyOnly('group', $id));
    }

    /** @return array<string, mixed> */
    private function keyOnly(string $type, int $id): array
    {
        return ($this->fed->enabled() ? $this->docs->keyOnly($type, $id) : null) ?? abort($type === 'group' && GoneGroups::wasPublic($id) ? 410 : 404);
    }

    public function site(): JsonResponse
    {
        abort_unless($this->fed->enabled(), 404);

        return $this->ap($this->docs->site());
    }

    public function note(string $kind, int $id): JsonResponse
    {
        abort_unless($this->fed->enabled(), 404);
        if ($kind === 'c') { // the community's own post about it, sent to Bluesky
            $p = Post::query()->with(['author', 'group', 'images'])->find($id);
            abort_unless($p !== null && $this->docs->publishable($p) && app(BlueskyStatus::class)->own($id), 404);

            return $this->ap(['@context' => $this->docs->context()] + $this->docs->communityNote($p));
        }
        if ($kind === 'a') { // an answer the community posted on Bluesky for a member
            abort_if(($note = app(BlueskyAnswers::class)->document($id)) === null, 404);

            return $this->ap(['@context' => $this->docs->context()] + $note);
        }
        $s = $kind === 'p' ? Post::query()->with(['author', 'group', 'images'])->find($id) : Reply::query()->with(['author', 'post.group'])->find($id);
        abort_unless($s !== null && $this->docs->publishable($s), 404);

        return $this->ap(['@context' => $this->docs->context()] + $this->docs->note($s));
    }

    /** Who follows: the count, not the list (that's theirs to share). */
    public function followers(string $type, int $id): JsonResponse
    {
        abort_unless($this->fed->enabled() && match ($type) {
            'site' => true,
            'group' => ($g = Group::query()->find($id)) !== null && $this->groups->canView(null, $g),
            default => $this->fed->shares(User::query()->find($id)),
        }, 404);
        $base = $type === 'site' ? $this->fed->siteUrl() : $this->fed->base().'/ap/'.($type === 'user' ? 'users' : 'groups').'/'.$id;

        return $this->ap(['@context' => 'https://www.w3.org/ns/activitystreams', 'id' => $base.'/followers', 'type' => 'OrderedCollection', 'totalItems' => $this->docs->followerCount($type, $id)]);
    }

    public function outbox(string $type, int $id): JsonResponse
    {
        abort_unless($this->fed->enabled(), 404);
        $base = $type === 'site' ? $this->fed->siteUrl() : $this->fed->base().'/ap/'.($type === 'user' ? 'users' : 'groups').'/'.$id;
        $posts = Post::query()->whereNull('hidden_at')->whereNull('fed_object')->when($type !== 'site', fn ($q) => $q->where($type === 'user' ? 'user_id' : 'group_id', $id))
            ->with(['author', 'group', 'images'])->orderByDesc('id')->limit(20)->get()->filter(fn (Post $p) => $this->docs->publishable($p));

        return $this->ap(['@context' => 'https://www.w3.org/ns/activitystreams', 'id' => $base.'/outbox', 'type' => 'OrderedCollection',
            'totalItems' => $posts->count(), 'orderedItems' => $posts->map(fn (Post $p) => $this->docs->create($this->docs->note($p)))->values()->all()]);
    }

    /** Answered at once; handled in the background (signature checked against the time it arrived). */
    public function inbox(Request $request, ?string $type = null, ?int $id = null): Response
    {
        if (! $this->fed->enabled()) {
            return response('', 404);
        }
        if ((int) $request->header('Content-Length', '0') > self::MAX_INBOX || strlen((string) $request->getContent()) > self::MAX_INBOX) {
            return response('', 413);
        }
        if ($type === 'group' && $id !== null && GoneGroups::wasPublic($id)) {
            return response('', 410);
        }
        $body = (string) $request->getContent();
        if (($kept = Inbox::keep($body)) === null || (app(Door::class)->closed() && ! Inbox::whileClosed($body))) {
            return response('', 202);
        }
        $headers = [];
        foreach ($request->headers->all() as $name => $values) {
            $headers[strtolower($name)] = implode(', ', $values);
        }
        $owner = $type !== null && $id !== null ? [$type, $id] : null;
        ProcessInbox::dispatch('post', $request->getRequestUri(), $headers, $kept, $owner, time(), $kept === $body ? null : Verifier::digest($body));

        return response('', 202);
    }

    /** @param array<string, mixed> $doc */
    private function ap(array $doc): JsonResponse
    {
        return response()->json($doc, 200, ['Content-Type' => Fed::CTYPE, 'Cache-Control' => 'public, max-age=300', 'Vary' => 'Accept'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
