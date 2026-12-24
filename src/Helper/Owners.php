<?php

namespace Forumwright\Helper;

use Forumwright\Access\AccessResolver;
use Forumwright\Forum\PostAccess;
use Forumwright\Live\Live;
use Forumwright\Models\HelperLook;
use Forumwright\Models\MemberNotification;
use Forumwright\Models\Post;
use Forumwright\Models\User;
use Forumwright\Notifications\Notified;
use Illuminate\Database\Connection;
use Illuminate\Support\Collection;

/** Who hears from the helper: staff when a person is needed or an answer waits, the owners about money and errors. */
final class Owners
{
    /** What it tells: a person is needed, an answer waits, there are many of those, or something is up with the money or the key. */
    public const KINDS = ['helper_person', 'helper_waiting', 'helper_many', 'helper_owner'];

    /** More than this in an hour becomes one notice. */
    private const PER_HOUR = 20;

    /** People looked at: enough staff for any community. */
    private const MOST = 200;

    public function __construct(private readonly Connection $db, private readonly AccessResolver $access, private readonly PostAccess $posts, private readonly Setup $setup, private readonly Live $live) {}

    /** @param string $what warn, limit, key, unreadable, credit, refused, down or account */
    public function tell(string $what): void
    {
        foreach ($this->people('settings.manage')->filter(fn (User $u) => $this->access->can($u, 'admin.access')) as $user) {
            $this->notify($user, 'helper_owner', detail: $what);
        }
    }

    /** Once per discussion a day. $kind: helper_person or helper_waiting. */
    public function needed(HelperLook $look, Post $post, string $kind): void
    {
        $told = fn () => HelperLook::query()->where('told_at', '>', now()->subDay());
        if ($told()->where('post_id', $post->id)->exists()) {
            return;
        }
        $many = $told()->where('told_at', '>', now()->subHour())->count();
        $look->forceFill(['told_at' => now()])->save();
        if ($many > self::PER_HOUR) {
            return; // the notice that there are many is out already
        }
        foreach ($this->staff($post) as $user) {
            $many === self::PER_HOUR ? $this->notify($user, 'helper_many') : $this->notify($user, $kind, $post, $look->reply_id);
        }
    }

    /** @return Collection<int, User> who looks after this discussion, as the owner chose it */
    private function staff(Post $post): Collection
    {
        $admins = $this->setup->get('who') === 'admins';
        $muted = $this->db->table('member_mutes')->where('kind', 'thread')->where('value', (string) $post->id)->pluck('user_id')->all();

        return $this->people($admins ? 'admin.access' : 'moderate.posts')
            ->filter(fn (User $u) => $this->posts->canModerate($u, $post) && (! $admins || $this->access->can($u, 'admin.access')) && ! in_array($u->id, $muted));
    }

    /** @return Collection<int, User> members with a role that may allow this somewhere; the caller asks about each */
    private function people(string $permission): Collection
    {
        $roles = $this->access->roles();
        $allows = $this->db->table('role_permissions')->where('permission', $permission)->where('effect', 'allow')->pluck('role_id')->all();
        $ids = $roles->filter(fn ($r) => $r->grants_all || in_array($r->id, $allows))->pluck('id')->all();

        return User::query()->active()->whereIn('id', fn ($q) => $q->from('role_user')->select('user_id')->whereIn('role_id', $ids ?: [0]))
            ->with('assignedRoles')->orderBy('id')->limit(self::MOST)->get()->reject(fn (User $u) => $this->setup->is($u));
    }

    private function notify(User $user, string $kind, ?Post $post = null, ?int $reply = null, ?string $detail = null): void
    {
        $n = MemberNotification::query()->create(['user_id' => $user->id, 'kind' => $kind, 'count' => 1, 'actors' => [], 'post_id' => $post?->id, 'reply_id' => $reply, 'detail' => $detail]);
        $this->db->afterCommit(function () use ($user, $n, $kind): void {
            $this->live->user($user->id);
            event(new Notified($user->id, $n->id, $kind));
        });
    }
}
