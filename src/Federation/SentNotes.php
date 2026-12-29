<?php

namespace Forumwright\Federation;

use Forumwright\Forum\TagAccess;
use Forumwright\Groups\GroupAccess;
use Forumwright\Models\Group;
use Forumwright\Models\Post;
use Forumwright\Models\Reply;
use Forumwright\Models\Tag;
use Forumwright\Models\User;
use Forumwright\Moderation\ModQueue;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The record of what members have on other servers: each post and reply that went out, and every server a member,
 * group or the community ever had a follower on, people who left since included. A note leaves the record before the
 * servers are asked to delete it, and never comes back: that's what keeps a late retry or an edit from reposting it.
 */
final class SentNotes
{
    public function __construct(private readonly Fed $fed, private readonly Bluesky $bluesky, private readonly GroupAccess $groups, private readonly TagAccess $tags) {}

    public function add(Post|Reply $s): void
    {
        $post = $s instanceof Post ? $s : $s->post;
        DB::table('fed_notes')->insertOrIgnore(['type' => $s instanceof Post ? 'p' : 'r', 'note_id' => $s->id, 'post_id' => $post->id, 'author_id' => $s->user_id, 'group_id' => $post->group_id]);
    }

    public function has(string $type, int $id): bool
    {
        return DB::table('fed_notes')->where('type', $type)->where('note_id', $id)->whereNull('taken_at')->exists();
    }

    /** It's out there: what we wrote down about it. */
    public function find(Post|Reply $s): ?object
    {
        return DB::table('fed_notes')->where('type', $s instanceof Post ? 'p' : 'r')->where('note_id', $s->id)->whereNull('taken_at')->first();
    }

    /** Off the record, once: null when it never went out, or someone else is taking it. done() once its Deletes are queued. */
    public function take(string $type, int $id): ?object
    {
        $row = DB::table('fed_notes')->where('type', $type)->where('note_id', $id)->first();
        $mine = $row !== null && DB::table('fed_notes')->where('id', $row->id)
            ->where(fn (Builder $q) => $q->whereNull('taken_at')->orWhere('taken_at', '<', $this->interrupted()))->update(['taken_at' => now()]) === 1;

        return $mine ? $row : null;
    }

    /** @param list<int> $ids */
    public function done(array $ids): void
    {
        DB::table('fed_notes')->whereIn('id', $ids)->delete();
    }

    /** Taken longer ago than this and still there: whoever took it was stopped before its Deletes were queued. */
    private function interrupted(): Carbon
    {
        return now()->subMinutes(15);
    }

    public function reached(string $ownerType, int $ownerId, string $inbox): void
    {
        DB::table('fed_reached')->insertOrIgnore(['owner_type' => $ownerType, 'owner_id' => $ownerId, 'inbox' => $inbox, 'inbox_hash' => hash('sha256', $inbox)]);
    }

    /**
     * Every server that may hold a copy: the author's, the group's and (for a post) the community's followers, then
     * and now, whoever a reply answered, and the Bluesky bridge if the author is on it.
     *
     * @return list<string>
     */
    public function holders(object $note, ?User $author): array
    {
        $owners = array_values(array_filter([
            ['user', (int) $note->author_id],
            $note->group_id !== null ? ['group', (int) $note->group_id] : null,
            $note->type === 'p' ? ['site', 0] : null,
            $note->early ? ['early', 0] : null,
        ]));
        $inboxes = collect($owners)->flatMap(fn (array $o) => $this->inboxes($o[0], $o[1]));
        if ($author !== null && $this->bluesky->bridged($author) && ($bridge = $this->bluesky->inbox()) !== null) {
            $inboxes->push($bridge);
        }

        return $inboxes->unique()->filter(fn (string $i) => $this->fed->allows($i))->values()->all();
    }

    /** @return list<string> */
    public function inboxes(string $type, int $id): array
    {
        $now = DB::table('fed_followers')->join('fed_remote_actors', 'fed_remote_actors.id', '=', 'fed_followers.remote_actor_id')
            ->where('fed_followers.owner_type', $type)->where('fed_followers.owner_id', $id)->get(['fed_remote_actors.inbox', 'fed_remote_actors.shared_inbox'])
            ->map(fn (object $r) => (string) ($r->shared_inbox ?: $r->inbox));

        return $now->merge(DB::table('fed_reached')->where('owner_type', $type)->where('owner_id', $id)->pluck('inbox'))->unique()->values()->all();
    }

    /**
     * What's on the record but a guest can't read here any more, newest first, and what an interrupted run left
     * behind. What only waits for a moderator stays until someone decides. A quick look in the database; whoever acts
     * on it asks Documents::publishable(), which has the last word.
     *
     * @return Collection<int, \stdClass>
     */
    public function notPublic(int $limit, ?int $before = null): Collection
    {
        $groups = Group::query()->withoutGlobalScope(Group::GOING)->whereIn('id', DB::table('fed_notes')->whereNotNull('group_id')->select('group_id'))->get()
            ->reject(fn (Group $g) => $this->groups->canView(null, $g))->pluck('id')->all();
        $tags = $this->tags->visible(null)->keys()->all();
        $hidden = fn (string $table) => fn (Builder $q) => $q->whereNotNull($table.'.hidden_at')
            ->where(fn (Builder $w) => $w->whereNull($table.'.hidden_reason')->orWhere($table.'.hidden_reason', '!=', ModQueue::HELD));

        return DB::table('fed_notes')
            ->leftJoin('posts', 'posts.id', '=', 'fed_notes.post_id')
            ->leftJoin('replies', fn ($j) => $j->on('replies.id', '=', 'fed_notes.note_id')->where('fed_notes.type', '=', 'r'))
            ->leftJoin('users', 'users.id', '=', 'fed_notes.author_id')
            ->when($before !== null, fn (Builder $q) => $q->where('fed_notes.id', '<', $before))
            ->where(fn (Builder $q) => $q->whereNull('fed_notes.taken_at')->orWhere('fed_notes.taken_at', '<', $this->interrupted()))
            ->where(fn (Builder $q) => $q->whereNotNull('fed_notes.taken_at')->orWhereNull('posts.id')->orWhere($hidden('posts'))
                ->orWhere(fn (Builder $r) => $r->where('fed_notes.type', 'r')->where(fn (Builder $x) => $x->whereNull('replies.id')->orWhere($hidden('replies'))))
                ->orWhereNull('users.id')->orWhere('users.fed_share', false)->orWhereNotNull('users.suspended_at')->orWhereNotNull('users.anonymized_at')
                ->orWhereIn('posts.group_id', $groups)
                ->orWhere(fn (Builder $t) => $t->whereNull('posts.group_id')->where(fn (Builder $m) => $m->whereNull('posts.main_tag_id')->orWhereNotIn('posts.main_tag_id', $tags))))
            ->orderByDesc('fed_notes.id')->limit($limit)->get(['fed_notes.*']);
    }

    /** How many posts and replies would come down: a member's, a group's, a tag's, or everyone's. For the warning before saving. $alone: without the tags inside. */
    public function count(User|Group|Tag|null $of = null, bool $alone = false): int
    {
        if (! $this->fed->enabled()) {
            return 0;
        }

        return DB::table('fed_notes')->whereNull('taken_at')
            // Where nobody elsewhere ever followed someone here or was answered, as in a new community, nothing of ours is there.
            ->where(fn (Builder $q) => $q->whereExists(DB::table('fed_reached'))->orWhereExists(DB::table('fed_followers')))
            ->when($of instanceof User, fn (Builder $q) => $q->where('author_id', $of?->getKey()))
            ->when($of instanceof Group, fn (Builder $q) => $q->where('group_id', $of?->getKey()))
            ->when($of instanceof Tag, fn (Builder $q) => $q->whereIn('post_id', DB::table('post_tag')->select('post_id')->where('is_primary', true)
                ->whereIn('tag_id', $alone ? [$of?->getKey()] : $this->tags->withFollowers($of))))
            ->count();
    }
}
