<?php

namespace Forumwright\Embeds\Places;

use Forumwright\Activity\Pulse;
use Forumwright\Embeds\Place;
use Forumwright\Forum\PostAccess;
use Forumwright\Http\Controllers\DiscussionController;
use Forumwright\Members\Mutes;
use Forumwright\Models\Post;
use Forumwright\Models\Reply;
use Forumwright\Models\User;
use Illuminate\Support\Facades\DB;

/** Discussions, posts in groups, and one reply in either (#r12). */
final class Posts implements Place
{
    public function __construct(private readonly PostAccess $access, private readonly Mutes $mutes) {}

    public function key(string $path, string $part): ?string
    {
        if (! preg_match('~^(?:d|groups/[a-z0-9-]+)/(\d{1,18})(?:-[a-z0-9-]*)?$~', $path, $post)) {
            return null;
        }

        return $post[1].(preg_match('/^r(\d{1,18})$/', $part, $reply) ? ':'.$reply[1] : '');
    }

    public function open(array $keys, ?User $reader): array
    {
        $ids = array_map(fn (string $k): int => (int) strtok($k, ':'), $keys);
        $muted = $this->mutes->of($reader)['person'];
        $quiet = fn (Post|Reply $p): bool => $p->hidden_at !== null || ($p->user_id !== null && in_array((string) $p->user_id, $muted, true));
        $posts = $this->access->known($reader, array_values(array_unique($ids)))
            // A course's questions are read on their lesson.
            ->reject(fn (Post $p): bool => $quiet($p) || $p->group?->course_id !== null)
            ->load(['author:id,handle,display_name,avatar_path', 'prefix', 'images']);
        if ($posts->isEmpty()) {
            return [];
        }
        $said = array_values(array_filter(array_map(fn (string $k): int => (int) substr((string) strstr($k, ':'), 1), $keys)));
        $replies = Reply::query()->with('author:id,handle,display_name,avatar_path')->whereIn('post_id', $posts->keys())
            ->whereIn('id', [...$said, ...$posts->pluck('solved_reply_id')->filter()->all()])->get()->reject($quiet)->keyBy('id');
        $people = DiscussionController::repliers($posts->values());
        $live = DB::table('replies')->whereIn('post_id', $posts->keys())->whereNull('hidden_at')->where('created_at', '>=', now()->subMinutes(Pulse::WINDOW))
            ->groupBy('post_id')->havingRaw('count(*) >= ?', [Pulse::MIN_REPLIES])->selectRaw('post_id, count(*) as n')->pluck('n', 'post_id');
        $cards = [];
        foreach ($keys as $key) {
            [$id, $r] = [...array_map(intval(...), explode(':', $key)), 0];
            $post = $posts->get($id);
            $reply = $r === 0 ? null : $replies->get($r);
            if ($post === null) {
                continue;
            }
            $cards[$key] = $reply !== null && $reply->post_id === $id
                ? ['forumwright::embeds.reply', ['post' => $post, 'reply' => $reply]]
                : ['forumwright::embeds.post', ['post' => $post, 'people' => $people[$id]['people'] ?? collect(), 'live' => (int) ($live[$id] ?? 0), 'answer' => $post->solved_reply_id === null ? null : $replies->get($post->solved_reply_id)]];
        }

        return $cards;
    }
}
