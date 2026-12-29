<?php

namespace Forumwright\Members;

use Forumwright\Models\User;
use Illuminate\Database\Connection;

/** Site-wide blocks. Blocking someone also unfollows both ways and ends a connection (or a request) between them. */
final class Blocks
{
    public function __construct(private readonly Connection $db, private readonly Follows $follows) {}

    public function block(User $blocker, User $blocked): void
    {
        if ($blocker->is($blocked)) {
            return;
        }
        $this->db->table('user_blocks')->insertOrIgnore(['blocker_id' => $blocker->id, 'blocked_id' => $blocked->id, 'created_at' => now()]);
        $this->follows->unfollow($blocker, $blocked);
        $this->follows->unfollow($blocked, $blocker);
        app(Connections::class)->cut($blocker, $blocked);
        event(new Blocked((int) $blocker->id, (int) $blocked->id));
    }

    public function unblock(User $blocker, User $blocked): void
    {
        $this->db->table('user_blocks')->where('blocker_id', $blocker->id)->where('blocked_id', $blocked->id)->delete();
    }

    public function hasBlocked(User $blocker, User $blocked): bool
    {
        return $this->db->table('user_blocks')->where('blocker_id', $blocker->id)->where('blocked_id', $blocked->id)->exists();
    }

    /** Either one blocked the other. */
    public function between(User $a, User $b): bool
    {
        return $this->db->table('user_blocks')
            ->where(fn ($q) => $q->where('blocker_id', $a->id)->where('blocked_id', $b->id))
            ->orWhere(fn ($q) => $q->where('blocker_id', $b->id)->where('blocked_id', $a->id))
            ->exists();
    }
}
