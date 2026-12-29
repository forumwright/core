<?php

namespace Forumwright\Members;

use Forumwright\Helper\Setup;
use Forumwright\Models\User;
use Forumwright\Notifications\Notifier;
use Forumwright\Support\InTurn;
use Illuminate\Database\Connection;

/**
 * Follow and unfollow. The pair is unique in the database, so a double click or two tabs can't follow twice;
 * the counters move only when a row really went in or out, written with CASE so an unsigned counter can't
 * go below zero (MySQL refuses that with an error, not a wrap).
 */
final class Follows
{
    public function __construct(private readonly Connection $db, private readonly Notifier $notifier) {}

    public function follow(User $follower, User $followee): bool
    {
        if ($follower->is($followee)) {
            throw new \InvalidArgumentException('A member cannot follow themselves.');
        }
        if (app(Setup::class)->is($followee)) {
            return false; // the AI helper
        }

        $added = $this->db->transaction(function () use ($follower, $followee) {
            InTurn::hold('users', $follower->id, $followee->id);
            $added = $this->db->table('follows')->insertOrIgnore([
                'follower_id' => $follower->id, 'followee_id' => $followee->id,
                'accepted_at' => now(), 'created_at' => now(),
            ]);
            if ($added === 0) {
                return false;
            }
            $this->db->table('users')->where('id', $follower->id)->increment('following_count');
            $this->db->table('users')->where('id', $followee->id)->increment('followers_count');

            return true;
        }, InTurn::TRIES);
        if ($added) {
            $this->notifier->notify($followee, 'follow', $follower);
        }

        return $added;
    }

    public function unfollow(User $follower, User $followee): bool
    {
        return $this->db->transaction(function () use ($follower, $followee) {
            InTurn::hold('users', $follower->id, $followee->id);
            $removed = $this->db->table('follows')
                ->where('follower_id', $follower->id)->where('followee_id', $followee->id)->delete();
            if ($removed === 0) {
                return false;
            }
            $this->decrement($follower->id, 'following_count');
            $this->decrement($followee->id, 'followers_count');

            return true;
        }, InTurn::TRIES);
    }

    public function isFollowing(User $follower, User $followee): bool
    {
        return $this->db->table('follows')
            ->where('follower_id', $follower->id)->where('followee_id', $followee->id)->exists();
    }

    private function decrement(int $userId, string $column): void
    {
        $wrapped = $this->db->getQueryGrammar()->wrap($column);
        $this->db->table('users')->where('id', $userId)->update([
            $column => $this->db->raw("CASE WHEN {$wrapped} > 0 THEN {$wrapped} - 1 ELSE 0 END"),
        ]);
    }
}
