<?php

namespace Forumwright\Federation;

use Forumwright\Door\Door;
use Forumwright\Models\Post;
use Forumwright\Models\Reply;
use Forumwright\Reactions\Reactions;
use Illuminate\Support\Facades\DB;

/**
 * Reactions here to something that came from the fediverse or Bluesky are one plain like there, from the community:
 * no member's name goes along. It's undone when the last reaction goes.
 */
final class Likes
{
    public function __construct(private readonly Fed $fed, private readonly Bluesky $bluesky, private readonly Documents $docs) {}

    public function reacted(Post|Reply $s): void
    {
        if (($s->via === 'fediverse' || $s->via === 'bluesky') && $s->fed_object !== null && $this->fed->enabled() && ($s->via !== 'bluesky' || $this->bluesky->bridged(null))) {
            SendLike::dispatch(self::type($s), (int) $s->id)->delay(now()->addSeconds(SendLike::WAIT));
        }
    }

    /** What's right now, whatever happened since it was asked for. */
    public function settle(string $type, int $id): void
    {
        $s = $type === 'p' ? Post::query()->find($id) : Reply::query()->with('post')->find($id);
        if ($s === null || $s->fed_object === null || ! $this->fed->enabled()) {
            return;
        }
        $to = DB::table('fed_remote_actors')->where('user_id', $s->user_id)->whereNull('blocked_at')->first(['uri', 'inbox', 'shared_inbox', 'domain']);
        if ($to === null || ! $to->inbox || ! $this->fed->allows((string) $to->domain)) {
            return;
        }
        $number = DB::table('fed_likes')->where('type', $type)->where('note_id', $id)->value('number');
        $door = app(Door::class);
        $wanted = $door->aboutCopies(fn (): bool => $this->docs->open($s)) && $this->liked($s);
        if ($wanted === ($number !== null) || ($wanted && $door->closed())) { // closed: no new ones, and those that are there stay
            return;
        }
        if ($wanted) {
            $number = (int) now()->getPreciseTimestamp(3);
            if (DB::table('fed_likes')->insertOrIgnore(['type' => $type, 'note_id' => $id, 'number' => $number]) === 0) {
                return;
            }
            $activity = $this->docs->like($type, $id, $number, $s->fed_object, $to->uri);
        } else {
            if (DB::table('fed_likes')->where(['type' => $type, 'note_id' => $id, 'number' => $number])->delete() === 0) {
                return;
            }
            $activity = $this->docs->unlike($type, $id, (int) $number, $s->fed_object, $to->uri);
        }
        Deliver::dispatch(['site', 0], [(string) ($to->shared_inbox ?: $to->inbox)], $activity);
    }

    /** A like tried again later must not come after its own undoing. */
    public function current(string $type, int $id, int $number): bool
    {
        return DB::table('fed_likes')->where(['type' => $type, 'note_id' => $id, 'number' => $number])->exists();
    }

    /** Whether a member who shares outside reacted to it as a whole, and kindly. */
    private function liked(Post|Reply $s): bool
    {
        return DB::table('reactions')->join('users', 'users.id', '=', 'reactions.user_id')->where('reactions.subject_type', $s instanceof Post ? 'post' : 'reply')->where('reactions.subject_id', $s->id)
            ->where('reactions.spot', '')->whereIn('reactions.kind', Reactions::LIKES)->where('users.fed_share', true)->whereNull('users.suspended_at')->whereNull('users.anonymized_at')->whereNull('users.fed_remote_actor_id')->exists();
    }

    private static function type(Post|Reply $s): string
    {
        return $s instanceof Post ? 'p' : 'r';
    }
}
