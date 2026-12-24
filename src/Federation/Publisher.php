<?php

namespace Forumwright\Federation;

use Forumwright\Models\Group;
use Forumwright\Models\Post;
use Forumwright\Models\Reply;
use Forumwright\Models\User;
use Forumwright\Networks\Networks;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Sends what members post to their followers elsewhere: a new discussion, group post or reply as a Create from its
 * author, and in a public group an Announce from the group to the group's followers (FEP-1b12, and a plain boost of the
 * post for servers that don't know that). A reply also goes to
 * the server of whoever it answers, if they're elsewhere. Only what a guest could see; never from a member who opted
 * out. Queued, in chunks of shared inboxes, so posting never waits on other servers.
 */
final class Publisher
{
    private const CHUNK = 200;

    /** Notes taken back from a server in one go. */
    private const PER_SERVER = 30;

    public function __construct(private readonly Documents $docs, private readonly Fed $fed, private readonly Bluesky $bluesky, private readonly BlueskyStatus $status, private readonly SentNotes $sent, private readonly Keys $keys, private readonly Networks $networks) {}

    public function published(Post $post): void
    {
        $this->networks->posted($post);
        if (! $this->docs->publishable($post)) {
            return;
        }
        $this->sent->add($post);
        $create = $this->docs->create($this->docs->note($post));
        $this->send(['user', (int) $post->user_id], $this->wanted($post, $this->inboxes('user', (int) $post->user_id)), $create);
        if ($post->group_id !== null && ($group = $post->group) && $group->visibility === Group::PUBLIC) {
            $inboxes = $this->wanted($post, $this->inboxes('group', $group->id));
            $this->send(['group', $group->id], $inboxes, $this->docs->announce($group, $create));
            $this->send(['group', $group->id], array_values(array_diff($inboxes, [$this->bluesky->inbox()])), $this->docs->boost($group, $post));
        }
        // And the community passes every new public post on to whoever follows the whole community.
        $inboxes = $this->wanted($post, $this->inboxes('site', 0));
        $bridge = $this->bluesky->bridged(null) && ! $post->keptFrom('bluesky') ? $this->bluesky->inbox() : null;
        if ($bridge !== null && $this->status->posting() && $post->isThread() && $this->fed->allows($bridge)) {
            // On Bluesky the community posts it itself (title, link, picture), so it isn't passed on there as well.
            $inboxes = array_values(array_diff($inboxes, [$bridge]));
            $this->status->sent($post, $note = $this->docs->communityNote($post));
            $this->send(['site', 0], [$bridge], $this->docs->create($note));
        } elseif ($bridge !== null && in_array($bridge, $inboxes, true)) {
            $this->status->sent($post, null);
        }
        $this->send(['site', 0], $inboxes, $this->docs->announce(null, $create));
        $this->send(['site', 0], array_values(array_diff($inboxes, [$this->bluesky->inbox()])), $this->docs->boost(null, $post)); // the bridge gets one of them, as before
        DB::table('posts')->where('id', $post->id)->update(['fed_reach' => $this->reach($post)]);
    }

    /** How many different people elsewhere follow its author, its public group or the community (not the Bluesky bridge, or people on Bluesky). */
    private function reach(Post $post): int
    {
        if ($post->keptFrom('fediverse')) {
            return 0;
        }
        $public = $post->group_id !== null && $post->group?->visibility === Group::PUBLIC;

        $who = DB::connection()->getQueryGrammar()->wrap('fed_followers.remote_actor_id');

        return (int) DB::table('fed_followers')->join('fed_remote_actors', 'fed_remote_actors.id', '=', 'fed_followers.remote_actor_id')
            ->where(function ($q) use ($post, $public) {
                $q->where(fn ($w) => $w->where('fed_followers.owner_type', 'user')->where('fed_followers.owner_id', (int) $post->user_id))
                    ->orWhere(fn ($w) => $w->where('fed_followers.owner_type', 'site')->where('fed_followers.owner_id', 0));
                if ($public) {
                    $q->orWhere(fn ($w) => $w->where('fed_followers.owner_type', 'group')->where('fed_followers.owner_id', (int) $post->group_id));
                }
            })
            ->where('fed_remote_actors.domain', '!=', Bluesky::DOMAIN)
            ->groupBy('fed_remote_actors.domain')->selectRaw("count(distinct {$who}) as n")->addSelect('fed_remote_actors.domain')->get()
            ->filter(fn (object $r) => $this->fed->allows((string) $r->domain))->sum('n');
    }

    public function replied(Reply $reply): void
    {
        $this->networks->posted($reply);
        if (! $this->docs->publishable($reply)) {
            return;
        }
        $this->sent->add($reply);
        $create = $this->docs->create($this->docs->note($reply));
        $inboxes = $this->inboxes('user', (int) $reply->user_id);
        $remote = $this->docs->answered($reply);
        if ($remote?->inbox) { // someone on a chat network has none
            $inboxes[] = $inbox = (string) ($remote->shared_inbox ?: $remote->inbox);
            $this->sent->reached('user', (int) $reply->user_id, $inbox); // they may not follow anyone here
        }
        $this->send(['user', (int) $reply->user_id], $this->wanted($reply, array_values(array_unique($inboxes))), $create);
        $post = $reply->post;
        if ($post->group_id !== null && ($group = $post->group) && $group->visibility === Group::PUBLIC) {
            $this->send(['group', $group->id], $this->wanted($reply, $this->inboxes('group', $group->id)), $this->docs->announce($group, $create));
        }
    }

    /**
     * Edited here: every server that has it shows the new text. Its author says so to all of them; a group or the
     * community passes that on to its own followers, as it did the post.
     */
    public function edited(Post|Reply $s): void
    {
        $this->networks->edited($s);
        if (! $this->docs->publishable($s) || ($row = $this->sent->find($s)) === null) {
            return; // not public, or taken back from other servers: an edit doesn't put it there again
        }
        $update = $this->docs->update($this->docs->note($s));
        $all = $this->wanted($s, $this->sent->holders($row, $s->author));
        $bridge = $this->bluesky->inbox();
        $this->send(['user', (int) $s->user_id], $this->bluesky->bridged($s->author) ? $all : array_values(array_diff($all, [$bridge])), $update);
        // The community's own post about it on Bluesky says its title: Bluesky takes one edit, soon after.
        if ($s instanceof Post && $bridge !== null && $this->status->own($s->id) && $this->status->editOnce('fed_bluesky_posts', 'post_id', $s->id, $note = $this->docs->communityNote($s))) {
            $this->send(['site', 0], [$bridge], $this->docs->update($note + ['updated' => now()->toIso8601ZuluString()]));
        }
        $group = ($s instanceof Post ? $s : $s->post)->group;
        foreach ([...($group === null ? [] : [['group', $group->id, $group]]), ...($s instanceof Post ? [['site', 0, null]] : [])] as [$type, $id, $by]) {
            $this->send([$type, $id], array_values(array_diff(array_intersect($all, $this->sent->inboxes($type, $id)), [$bridge])), $this->docs->announce($by, $update));
        }
    }

    /** Taken down here: tell every server that may have it. */
    public function removed(Post|Reply $s, int $authorId): void
    {
        $this->networks->removed($s);
        if (! $this->fed->enabled() || $s->fed_object !== null) {
            return;
        }
        if (($row = $this->sent->take($s instanceof Post ? 'p' : 'r', (int) $s->id)) !== null) {
            $this->askToDelete($this->orders($row, User::query()->find($authorId)));
            $this->sent->done([(int) $row->id]);
        }
        if ($s instanceof Post) {
            $this->status->own($s->id) ? $this->withdraw($s->id) : $this->status->drop($s->id);
        }
    }

    /**
     * Takes the next few posts and replies that aren't public any more back from other servers: as many as fit in a
     * minute at the set pace, spread over it, so neither they nor our own queue are flooded.
     *
     * @return int|null seconds until the next batch; null: nothing left
     */
    public function takeBack(): ?int
    {
        if (! $this->fed->enabled()) {
            return null;
        }
        $pace = max(1, (int) config('forumwright.federation_deletes_per_minute', 120));
        $orders = $taken = $disagreed = [];
        $asked = 0;
        $more = false;
        $before = null;
        do {
            $rows = $this->sent->notPublic(self::CHUNK, $before);
            $before = $rows->last()?->id;
            $posts = Post::query()->with(['author', 'group', 'tags'])->whereIn('id', $rows->where('type', 'p')->pluck('note_id')->all())->get()->keyBy('id');
            $replies = Reply::query()->with(['author', 'post.group', 'post.tags'])->whereIn('id', $rows->where('type', 'r')->pluck('note_id')->all())->get()->keyBy('id');
            $authors = User::query()->whereIn('id', $rows->pluck('author_id')->unique()->all())->get()->keyBy('id');
            foreach ($rows as $row) {
                $note = ($row->type === 'p' ? $posts : $replies)->get($row->note_id);
                if ($row->taken_at === null && $note !== null && $this->docs->publishable($note, held: true)) {
                    $disagreed[] = $row->type.'/'.$row->note_id;

                    continue;
                }
                $new = $this->orders($row, $authors->get($row->author_id));
                $n = array_sum(array_map('count', $new));
                if ($asked > 0 && ($asked + $n > $pace || count($taken) >= self::PER_SERVER)) {
                    $more = true;
                    break 2;
                }
                if ($this->sent->take($row->type, (int) $row->note_id) === null) {
                    continue;
                }
                foreach ($new as $inbox => $notes) {
                    $orders[$inbox] = [...$orders[$inbox] ?? [], ...$notes];
                }
                $asked += $n;
                $taken[] = (int) $row->id;
            }
            $full = $rows->count() === self::CHUNK;
            $more = $full && $taken !== [];
        } while ($full && $taken === []); // a page of nothing but disagreements must not hide what's behind it
        if ($disagreed !== [] && Cache::add('fed:takeback:disagreed', 1, 86400)) {
            Log::warning('Forumwright: these look hidden in the database but are public, so they were not taken back from other servers.', ['count' => count($disagreed), 'notes' => array_slice($disagreed, 0, 20)]);
        }
        $seconds = (int) ceil(60 * $asked / $pace);
        $this->askToDelete($orders, $seconds);
        $this->sent->done($taken);

        return $more ? ($asked === 0 ? 1 : max(60, $seconds)) : null;
    }

    /** @return array<string, list<array{0: string, 1: int, 2: int, 3: int|null}>> inbox => the author's Delete, and the group's or community's passing it on */
    private function orders(object $row, ?User $author): array
    {
        $delete = [(string) $row->type, (int) $row->note_id, (int) $row->author_id];
        $orders = array_fill_keys($this->sent->holders($row, $author), [[...$delete, null]]);
        $passedOn = array_filter([$row->type === 'p' ? 0 : null, $row->group_id === null ? null : (int) $row->group_id], fn (?int $g) => $g !== null);
        foreach ($passedOn as $group) {
            foreach (array_diff($this->sent->inboxes($group === 0 ? 'site' : 'group', $group), [$this->bluesky->inbox()]) as $inbox) {
                if (isset($orders[$inbox])) {
                    $orders[$inbox][] = [...$delete, $group];
                }
            }
        }

        return $orders;
    }

    /** @param array<string, list<array{0: string, 1: int, 2: int, 3: int|null}>> $orders */
    private function askToDelete(array $orders, int $over = 0): void
    {
        // A server without their key has to be able to fetch it, even though they (or the group) aren't public any more.
        $signers = [];
        foreach ($orders as $notes) {
            foreach ($notes as [, , $author, $group]) {
                $signers[$group === null ? 'user:'.$author : 'group:'.$group] = true;
            }
        }
        foreach (array_diff(array_keys($signers), ['group:0']) as $signer) {
            [$type, $id] = explode(':', $signer);
            $this->keys->keepFor($type, (int) $id);
        }
        $i = 0;
        foreach ($orders as $inbox => $notes) {
            DeliverDeletes::dispatch($inbox, $notes)->delay($over === 0 ? null : now()->addSeconds(intdiv($over * $i++, count($orders))));
        }
    }

    /** Everything the community posted on Bluesky that a guest can't read here any more is taken down there. */
    public function recall(): void
    {
        if (! $this->fed->enabled()) {
            return; // nothing goes out while federation is off; the first run after it's back catches up
        }
        DB::table('fed_bluesky_posts')->where('own', true)->select(['id', 'post_id'])->chunkById(self::CHUNK, function ($rows) {
            $posts = Post::query()->with(['author', 'group', 'tags'])->whereIn('id', $rows->pluck('post_id')->all())->get()->keyBy('id');
            foreach ($rows as $r) {
                $post = $posts->get($r->post_id);
                if ($post === null || ! $this->docs->publishable($post, held: true)) {
                    $this->withdraw((int) $r->post_id);
                }
            }
        });
    }

    /**
     * Something of ours that must not go out any more: taken down here, or not public, since it was queued. The
     * note itself, an edit of it, or a group or the community passing it on (that carries the same Create).
     *
     * @param  array<string, mixed>  $activity
     */
    public function outdated(array $activity): bool
    {
        if (($activity['type'] ?? null) === 'Announce' && is_array($activity['object'] ?? null)) {
            $activity = $activity['object'];
        } elseif (($activity['type'] ?? null) === 'Announce') {
            $activity = ['type' => 'Create', 'object' => ['id' => $activity['object'] ?? '']]; // a plain boost
        }
        if (($activity['type'] ?? null) === 'Like' && preg_match('~#like/([pr])/(\d+)/(\d+)$~', (string) ($activity['id'] ?? ''), $m)) {
            return ! app(Likes::class)->current($m[1], (int) $m[2], (int) $m[3]);
        }
        $id = is_array($activity['object'] ?? null) ? (string) ($activity['object']['id'] ?? '') : '';
        if (! in_array($activity['type'] ?? null, ['Create', 'Update'], true) || ! str_starts_with($id, $this->fed->base().'/') || ! preg_match('~/ap/notes/([prca])/(\d+)$~', $id, $m)) {
            return false;
        }
        if ($activity['type'] === 'Update' && in_array($m[1], ['a', 'c'], true) && ! $this->status->editable(...($m[1] === 'a' ? ['fed_bluesky_answers', 'reply_id'] : ['fed_bluesky_posts', 'post_id']), id: (int) $m[2])) {
            return true;
        }
        if ($m[1] === 'a') {
            return ! app(BlueskyAnswers::class)->current((int) $m[2]);
        }
        $note = match (true) {
            $m[1] !== 'c' && ! $this->sent->has($m[1], (int) $m[2]) => null, // taken back: it stays gone
            $m[1] === 'r' => Reply::query()->with(['author', 'post.group', 'post.tags'])->find((int) $m[2]),
            $m[1] === 'c' && ! $this->status->own((int) $m[2]) => null,
            default => Post::query()->with(['author', 'group', 'tags'])->find((int) $m[2]),
        };

        return $note === null || ! $this->docs->publishable($note);
    }

    /** The record goes first: a Create still waiting to be tried again sees it's gone and stays home. */
    private function withdraw(int $postId): void
    {
        if (($bridge = $this->bluesky->inbox()) === null) {
            return;
        }
        if (! $this->status->drop($postId)) {
            return;
        }
        $this->send(['site', 0], [$bridge], $this->docs->deleteCommunityNote($postId));
    }

    /**
     * The inboxes its author let it go to: Bluesky is the bridge's, every other one is the fediverse's.
     *
     * @param  list<string>  $inboxes
     * @return list<string>
     */
    private function wanted(Post|Reply $s, array $inboxes): array
    {
        if ($s->kept_from === null || $inboxes === []) {
            return $inboxes;
        }
        $bridge = $this->bluesky->inbox();

        return array_values(array_filter($inboxes, fn (string $i) => ! $s->keptFrom($i === $bridge ? 'bluesky' : 'fediverse')));
    }

    /** @return list<string> one inbox per server where possible (its shared inbox) */
    private function inboxes(string $type, int $id): array
    {
        return DB::table('fed_followers')->join('fed_remote_actors', 'fed_remote_actors.id', '=', 'fed_followers.remote_actor_id')
            ->where('fed_followers.owner_type', $type)->where('fed_followers.owner_id', $id)
            ->get(['fed_remote_actors.inbox', 'fed_remote_actors.shared_inbox', 'fed_remote_actors.domain'])
            ->filter(fn ($r) => $this->fed->allows((string) $r->domain))
            ->map(fn ($r) => (string) ($r->shared_inbox ?: $r->inbox))->unique()->values()->all();
    }

    /**
     * @param  array{0: string, 1: int}  $owner
     * @param  list<string>  $inboxes
     * @param  array<string, mixed>  $activity
     */
    private function send(array $owner, array $inboxes, array $activity): void
    {
        foreach (array_chunk($inboxes, self::CHUNK) as $chunk) {
            Deliver::dispatch($owner, $chunk, $activity);
        }
    }
}
