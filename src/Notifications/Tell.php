<?php

namespace Forumwright\Notifications;

use DateTimeInterface;
use Forumwright\Live\Live;
use Forumwright\Models\MemberNotification;
use Forumwright\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * Tells members something, from an extension (its kinds come from Extend\Notification). What members chose, blocks and
 * mutes always hold, and who hasn't confirmed their address or still waits to be approved isn't told. Unread ones of one kind about the same thing are one row, also when two are told at the same moment.
 */
final class Tell
{
    /** members() takes this many at once. */
    public const MOST = 500;

    private const LONGEST = 60;

    /** How many of the latest people a row remembers. */
    private const ACTORS = 3;

    /** A database may pick one of two transactions that wait for each other and undo it: that one is tried again. */
    private const TRIES = 3;

    public function __construct(private readonly Connection $db, private readonly Live $live, private readonly Notifier $notifier) {}

    /**
     * @param  string  $about  what it's about, a number for example. Unread ones about the same become one row
     * @param  User|null  $by  who did it, if somebody did
     * @param  bool  $quiet  in the bell only: no email and no push
     * @param  DateTimeInterface|null  $until  nothing is sent after this moment. In the bell it stays
     */
    public function member(int $userId, string $kind, string $about, ?User $by = null, bool $quiet = false, ?DateTimeInterface $until = null): void
    {
        self::check($about);
        Preferences::mustKnow($kind);
        $to = User::query()->active()->arrived()->fromHere()->find($userId);
        if ($to === null || $by?->is($to) || ! Preferences::wants($to, $kind) || ($by !== null && $this->notifier->apart($to, $by))) {
            return;
        }
        $until = self::moment($until);
        $sent = ! $quiet && ($until === null || $until->isFuture());
        $emailed = $sent && Preferences::waitsForEmail($to, $kind) ? null : now();
        $id = $this->db->transaction(function () use ($to, $kind, $about, $by, $quiet, $until, $emailed): int {
            // Written first and read then: from here on the row is ours until the end, and nobody else can make a second one.
            $this->write([$to->id], $kind, $about, $until);
            $row = MemberNotification::query()->where('fold', self::fold($to->id, $kind, $about))->lockForUpdate()->firstOrFail();
            $new = $row->count === 0;
            $actors = (array) ($row->actors ?? []);
            $row->forceFill([
                'count' => max(1, $row->count + ($by !== null && ! in_array($by->id, $actors, true) ? 1 : 0)),
                'actor_id' => $by->id ?? $row->actor_id,
                'actors' => $by === null ? $actors : array_slice(array_values(array_unique([$by->id, ...$actors])), 0, self::ACTORS),
            ] + ($quiet && ! $new ? [] : ['emailed_at' => $emailed, 'until' => $until]))->save();

            return $row->id;
        }, self::TRIES);
        $this->db->afterCommit(function () use ($to, $id, $kind, $sent): void {
            $this->live->user($to->id);
            if ($sent) {
                event(new Notified($to->id, $id, $kind));
            }
        });
    }

    /**
     * Many at once, always in the bell only. A fixed number of queries, however many they are, and pages that are open
     * aren't told: their bell asks by itself.
     *
     * @param  list<int>  $userIds  up to 500
     */
    public function members(array $userIds, string $kind, string $about, ?DateTimeInterface $until = null): void
    {
        self::check($about);
        if (count($userIds) > self::MOST) {
            throw new InvalidArgumentException('Tell::members() takes up to '.self::MOST.' members at once, and got '.count($userIds).'.');
        }
        Preferences::mustKnow($kind);
        // In the order of their numbers: two of these at the same moment wait for each other, and never both.
        $ids = User::query()->active()->arrived()->fromHere()->whereKey(array_values(array_unique($userIds)))->orderBy('id')->get(['id', 'notify_prefs', 'notify_digest'])
            ->filter(fn (User $u): bool => Preferences::wants($u, $kind))->modelKeys();
        if ($ids !== []) {
            $this->db->transaction(fn () => $this->write($ids, $kind, $about, self::moment($until), 1), self::TRIES);
        }
    }

    /**
     * One row for each: a new one, or the unread one about the same, which comes to the top.
     *
     * @param  array<int, int>  $userIds
     */
    private function write(array $userIds, string $kind, string $about, ?Carbon $until, int $count = 0): void
    {
        $now = now();
        MemberNotification::query()->toBase()->upsert(array_map(fn (int $id): array => ['user_id' => $id, 'kind' => $kind, 'detail' => $about, 'fold' => self::fold($id, $kind, $about),
            'count' => $count, 'actors' => '[]', 'until' => $until, 'emailed_at' => $now, 'created_at' => $now, 'updated_at' => $now], array_values($userIds)), ['fold'], ['updated_at']);
    }

    /**
     * The same for unread ones that belong together. A row that's read has none (OwnList). The member's number stands at its end,
     * so all rows of one call lie side by side in the index, in the order they're written. Scattered, two calls at the same
     * moment lock each other out on MySQL and MariaDB.
     */
    private static function fold(int $userId, string $kind, string $about): string
    {
        return substr(sha1($kind.'|'.$about), 0, 20).sprintf('%020d', $userId);
    }

    private static function check(string $about): void
    {
        if ($about === '' || mb_strlen($about) > self::LONGEST) {
            throw new InvalidArgumentException('What a notification is about takes 1 to '.self::LONGEST." characters: \"{$about}\".");
        }
    }

    private static function moment(?DateTimeInterface $at): ?Carbon
    {
        return $at === null ? null : Carbon::instance($at)->setTimezone((string) config('app.timezone'));
    }
}
