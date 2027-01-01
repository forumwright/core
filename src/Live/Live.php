<?php

namespace Forumwright\Live;

use Forumwright\Courses\Courses;
use Forumwright\Door\Door;
use Forumwright\Forum\PostAccess;
use Forumwright\Groups\GroupAccess;
use Forumwright\Models\Group;
use Forumwright\Models\Post;
use Forumwright\Models\User;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Support\Facades\Broadcast;
use Throwable;

/**
 * Live pushes, where the host runs a WebSocket server (Reverb). Without one this does nothing and pages simply ask
 * every so often. Channels: a member's own (their bell and messages), a thread, and the lists (discussions, a
 * group, the feed). Anything not open to guests is a private channel, joined only by who may see it.
 */
final class Live
{
    public function __construct(private readonly PostAccess $posts, private readonly GroupAccess $groups) {}

    public static function enabled(): bool
    {
        return ! in_array(config('broadcasting.default'), [null, 'null', 'log'], true);
    }

    /** Channel names the browser subscribes to, and which must be joined privately. */
    public static function postChannel(int $id): string
    {
        return 'fw.post.'.$id;
    }

    public function user(int ...$ids): void
    {
        $this->send(array_map(fn (int $id) => new PrivateChannel('fw.user.'.$id), array_values(array_unique($ids))));
    }

    /** Their open pages ask at once whether someone is calling. Never throws: without it the page asks a little later. */
    public function call(int ...$ids): void
    {
        if (! self::enabled() || $ids === []) {
            return;
        }
        try {
            broadcast(new CallNudge(array_map(fn (int $id) => new PrivateChannel('fw.user.'.$id), array_values(array_unique($ids)))));
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** A new reply: whoever has the thread open. */
    public function replied(Post $post): void
    {
        $this->send([$this->posts->canView(null, $post) ? new Channel(self::postChannel($post->id)) : new PrivateChannel(self::postChannel($post->id))]);
    }

    /** A new post: whoever has its list open. */
    public function posted(Post $post): void
    {
        $list = fn (string $name): Channel => app(Door::class)->closed() ? new PrivateChannel($name) : new Channel($name); // that something was written is nobody's business outside
        $channels = [$list('fw.list.feed')];
        if ($post->group_id === null) {
            $channels[] = $list('fw.list.discussions');
        } elseif (($group = Group::query()->find($post->group_id)) !== null) {
            $channels[] = $this->groups->canView(null, $group) ? new Channel('fw.list.group.'.$group->id) : new PrivateChannel('fw.list.group.'.$group->id);
        }
        $this->send($channels);
    }

    /** Who may join the private channels: exactly who may see what's behind them. */
    public static function channels(): void
    {
        Broadcast::channel('fw.user.{id}', fn (User $user, int $id) => self::mayJoinUser($user, $id));
        foreach (['fw.list.feed', 'fw.list.discussions'] as $list) {
            Broadcast::channel($list, fn (User $user): bool => app(Door::class)->lets($user));
        }
        Broadcast::channel('fw.post.{id}', fn (User $user, int $id) => self::mayJoinPost($user, $id));
        Broadcast::channel('fw.list.group.{id}', fn (User $user, int $id) => self::mayJoinGroup($user, $id));
    }

    public static function mayJoinUser(User $user, int $id): bool
    {
        return $user->id === $id && $user->hasVerifiedEmail();
    }

    public static function mayJoinPost(User $user, int $id): bool
    {
        return ($p = Post::query()->find($id)) !== null && app(PostAccess::class)->canRead($user, $p) && app(Courses::class)->threadOpens($user, $p);
    }

    public static function mayJoinGroup(User $user, int $id): bool
    {
        return ($g = Group::query()->find($id)) !== null && app(GroupAccess::class)->canView($user, $g);
    }

    /** @param list<Channel> $channels */
    private function send(array $channels): void
    {
        if (self::enabled() && $channels !== []) {
            Nudge::dispatch($channels);
        }
    }
}
