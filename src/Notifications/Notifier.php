<?php

namespace Forumwright\Notifications;

use Forumwright\Forum\PostAccess;
use Forumwright\Groups\GroupNews;
use Forumwright\Groups\Invites;
use Forumwright\Live\Live;
use Forumwright\Models\MemberNotification;
use Forumwright\Models\Post;
use Forumwright\Models\User;
use Forumwright\Support\InTurn;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;

/**
 * Tells members what happened to them: replies, replies to their replies, best answers, upvotes, reactions, new followers
 * and mentions. Never about their own actions, never from someone either of them has blocked, and never about
 * something they can't see (a private group they left). Alike unread things fold into one row, so a busy thread
 * is one line ("Aiko and 3 others replied to …"), not a wall.
 */
final class Notifier
{
    public const KINDS = ['reply', 'reply_to_reply', 'vote', 'reaction', 'best_answer', 'follow', 'mention', 'connect_request', 'connect_accept', GroupNews::KIND, 'missed_call', Invites::KIND];

    /** How many of the latest people a folded row remembers (for "Aiko, Tomás and 3 others"). */
    private const ACTORS = 3;

    /** Blocks are read straight from their table (Blocks itself depends on Follows, which notifies through here). */
    public function __construct(private readonly Connection $db, private readonly PostAccess $posts, private readonly Live $live) {}

    public function notify(User|int|null $recipient, string $kind, User $actor, ?Post $post = null, ?int $replyId = null, ?string $detail = null): void
    {
        Preferences::mustKnow($kind); // it would only be dropped below, without a word
        $to = $recipient instanceof User ? $recipient : ($recipient === null ? null : User::query()->find($recipient));
        if ($to === null || $to->is($actor) || $to->anonymized_at !== null || $to->isSuspended() || ! $to->isFromHere() || ! in_array($kind, self::KINDS, true)) {
            return;
        }
        if (! Preferences::wants($to, $kind)) {
            return; // they turned this type off, on the site and by email
        }
        if ($this->blocked($to, $actor)) {
            return;
        }
        $group = in_array($kind, [GroupNews::KIND, Invites::KIND], true) ? $detail : null; // "12:ask": the group, and what happened; an invitation has only the group
        // They muted this person, this thread, or the group people ask to join: nothing from it reaches them.
        $muted = $this->db->table('member_mutes')->where('user_id', $to->id)
            ->where(fn ($q) => $q->where(fn ($q) => $q->where('kind', 'person')->where('value', (string) $actor->id))
                ->when($post !== null, fn ($q) => $q->orWhere(fn ($q) => $q->where('kind', 'thread')->where('value', (string) $post->id)))
                ->when($group !== null && ($kind === Invites::KIND || str_ends_with($group, ':ask')), fn ($q) => $q->orWhere(fn ($q) => $q->where('kind', 'group')->where('value', (string) (int) $group))))
            ->exists();
        if ($muted) {
            return;
        }
        if ($post !== null && ! $this->posts->canRead($to, $post)) {
            return;
        }
        $emailed = Preferences::waitsForEmail($to, $kind) ? null : now();
        $id = $this->db->transaction(function () use ($to, $kind, $actor, $post, $replyId, $detail, $group, $emailed): int {
            InTurn::under('posts', $post?->id);
            InTurn::under('replies', $replyId);
            InTurn::hold('users', $to->id, $actor->id);
            // Fold into the unread row about the same thing, if there is one.
            $row = MemberNotification::query()->where('user_id', $to->id)->where('kind', $kind)->whereNull('read_at')
                ->where('post_id', $post?->id)->where('reply_id', $replyId)->when($group !== null, fn ($q) => $q->where('detail', $group))->first();
            $row = $row === null ? null : MemberNotification::query()->whereKey($row->id)->whereNull('read_at')->lockForUpdate()->first(); // read in this moment: a new one
            if ($row === null) {
                return (int) MemberNotification::query()->create(['user_id' => $to->id, 'kind' => $kind, 'actor_id' => $actor->id,
                    'post_id' => $post?->id, 'reply_id' => $replyId, 'count' => 1, 'actors' => [$actor->id], 'emailed_at' => $emailed] + ($detail === null ? [] : ['detail' => $detail]))->id;
            }
            $actors = array_values(array_unique([$actor->id, ...(array) ($row->actors ?? [])]));
            $row->forceFill([
                'actor_id' => $actor->id,
                'count' => in_array($actor->id, (array) ($row->actors ?? []), true) ? $row->count : $row->count + 1,
                'actors' => array_slice($actors, 0, self::ACTORS),
                'emailed_at' => $emailed,
            ] + ($detail === null ? [] : ['detail' => $detail]))->touch();

            return (int) $row->id;
        }, 3); // two at the same moment can wait for each other: the database undoes one, and that one tries again
        $this->live->user($to->id);
        event(new Notified($to->id, $id, $kind));
    }

    /** Whether this member hears nothing about that one: either blocked the other, or this one muted them. */
    public function apart(User $to, User $actor): bool
    {
        return $this->blocked($to, $actor) || $this->db->table('member_mutes')->where('user_id', $to->id)->where('kind', 'person')->where('value', (string) $actor->id)->exists();
    }

    private function blocked(User $to, User $actor): bool
    {
        return $this->db->table('user_blocks')
            ->where(fn ($q) => $q->where('blocker_id', $to->id)->where('blocked_id', $actor->id))
            ->orWhere(fn ($q) => $q->where('blocker_id', $actor->id)->where('blocked_id', $to->id))
            ->exists();
    }

    /** They now own a group, because its owner erased their account. Nobody did this to them, so nobody is named. */
    public function ownsGroup(int $userId, int $groupId): void
    {
        $this->tell($userId, 'group_owner', (string) $groupId);
    }

    /** Something that happened to them without anyone to name. For what also needs an email of its own, see TellMember. */
    public function tell(int $userId, string $kind, string $detail): void
    {
        $id = (int) MemberNotification::query()->create(['user_id' => $userId, 'kind' => $kind, 'count' => 1, 'actors' => [], 'detail' => $detail])->id;
        $this->db->afterCommit(function () use ($userId, $id, $kind): void {
            $this->live->user($userId);
            event(new Notified($userId, $id, $kind));
        });
    }

    /** A passkey was added to their account: it signs in without a password, so they hear about it even if they did it themselves. */
    public function passkeyAdded(int $userId, string $device): void
    {
        $id = (int) MemberNotification::query()->create(['user_id' => $userId, 'kind' => 'passkey_added', 'count' => 1, 'actors' => [], 'detail' => $device])->id;
        $this->live->user($userId);
        event(new Notified($userId, $id, 'passkey_added'));
    }

    public function unreadCount(User $user): int
    {
        return $this->unread($user)->count();
    }

    /** @return Builder<MemberNotification> */
    public function unread(User $user): Builder
    {
        return MemberNotification::query()->where('user_id', $user->id)->whereNull('read_at')->whereIn('kind', Preferences::onSite($user));
    }
}
