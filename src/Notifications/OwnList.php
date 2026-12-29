<?php

namespace Forumwright\Notifications;

use Forumwright\Live\Live;
use Forumwright\Models\MemberNotification;
use Forumwright\Models\Post;
use Forumwright\Models\Reply;
use Forumwright\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * What a member does with their own notifications: look at them, mark them read, delete them. Everything here is asked
 * for by whose list it is, so somebody else's number finds nothing.
 */
final class OwnList
{
    /** How long a deleted one can be brought back, in seconds. The button is there for seven; a slow connection gets longer. */
    private const UNDO = 600;

    /** Something new about the same thing is a row of its own then (Tell). */
    private const READ = ['fold' => null];

    public function __construct(private readonly Live $live) {}

    /** @return Builder<MemberNotification> what the bell and the page show, newest first */
    public function shown(User $user): Builder
    {
        return MemberNotification::query()->where('user_id', $user->id)->whereIn('kind', Preferences::onSite($user))->orderByDesc('updated_at')->orderByDesc('id');
    }

    /**
     * They have these in front of them: an email about them would be old news. Being read is up to them, and something
     * new about the same thing (which folds into the row) goes out as before.
     *
     * @param  Collection<int, MemberNotification>  $rows
     */
    public function seen(Collection $rows): void
    {
        $ids = $rows->whereNull('read_at')->whereNull('emailed_at')->modelKeys();
        if ($ids !== []) {
            MemberNotification::query()->whereKey($ids)->toBase()->update(['emailed_at' => now()]);
        }
    }

    public function read(User $user, int $id): void
    {
        $row = $this->own($user, $id);
        if ($row->read_at === null) {
            MemberNotification::query()->whereKey($row->id)->toBase()->update(self::READ + ['read_at' => now()]); // toBase: when it happened stays
            $this->live->user($user->id);
        }
    }

    /** @param Carbon|null $until when their list was made: what came in after it hasn't been seen, and stays */
    public function readAll(User $user, ?Carbon $until = null): void
    {
        $this->all($user, $until)->whereNull('read_at')->toBase()->update(self::READ + ['read_at' => now()]);
        $this->live->user($user->id);
    }

    public function delete(User $user, int $id): void
    {
        $row = $this->own($user, $id);
        Cache::put(self::key($user, $id), $row->getAttributes(), self::UNDO);
        $row->delete();
        $this->live->user($user->id);
    }

    /** Puts one back as it was. False when it's too late, or what it was about is gone by now. */
    public function undo(User $user, int $id): bool
    {
        $row = Cache::pull(self::key($user, $id));
        if (! is_array($row)
            || ($row['post_id'] !== null && ! Post::query()->whereKey($row['post_id'])->exists())
            || ($row['reply_id'] !== null && ! Reply::query()->whereKey($row['reply_id'])->exists())
            || ($row['actor_id'] !== null && ! User::query()->whereKey($row['actor_id'])->exists())) {
            return false;
        }
        if (($row['fold'] ?? null) !== null && MemberNotification::query()->where('fold', $row['fold'])->exists()) {
            $row['fold'] = null; // there's a newer one about the same thing since
        }
        $back = MemberNotification::query()->toBase()->insertOrIgnore($row) === 1;
        $this->live->user($user->id);

        return $back;
    }

    /**
     * Those there's nothing to show for anymore, says the extension they're from: no number stays on the bell with nothing behind it.
     *
     * @param  list<int>  $ids
     */
    public static function nothingBehind(array $ids): void
    {
        if ($ids !== []) {
            MemberNotification::query()->whereKey($ids)->whereNull('read_at')->toBase()->update(self::READ + ['read_at' => now()]);
        }
    }

    public function deleteAll(User $user, ?Carbon $until = null): void
    {
        $this->all($user, $until)->delete();
        $this->live->user($user->id);
    }

    private function own(User $user, int $id): MemberNotification
    {
        return MemberNotification::query()->where('user_id', $user->id)->findOrFail($id);
    }

    /**
     * Everything the list shows them. Not what they only get by email, or what's from an extension that's off: they never saw that here.
     *
     * @return Builder<MemberNotification>
     */
    private function all(User $user, ?Carbon $until): Builder
    {
        return MemberNotification::query()->where('user_id', $user->id)->whereIn('kind', Preferences::onSite($user))
            ->when($until !== null, fn (Builder $q) => $q->where('updated_at', '<=', $until));
    }

    private static function key(User $user, int $id): string
    {
        return 'fw:notification-undo:'.$user->id.':'.$id;
    }
}
