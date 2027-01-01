<?php

namespace Forumwright\Groups;

use Closure;
use Forumwright\Access\AccessResolver;
use Forumwright\Access\AuditLog;
use Forumwright\Live\Live;
use Forumwright\Members\Zones;
use Forumwright\Models\Group;
use Forumwright\Models\GroupInvite;
use Forumwright\Models\GroupMember;
use Forumwright\Models\MemberNotification;
use Forumwright\Models\Report;
use Forumwright\Models\User;
use Forumwright\Notifications\Notifier;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Cache\RateLimiter;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Inviting people into a group. Nobody is in by being invited: they say yes themselves, and Groups::join() lets them in,
 * inside the lock every way in goes through. A "no" is nobody's business: whoever runs the group sees an open invitation
 * until its date.
 */
final class Invites
{
    /** The notification's kind. "detail" is the group's number. */
    public const KIND = 'group_invite';

    public const DAYS = 30;

    public const WORDS = 200;

    /** At most at once in the dialog. */
    public const PICKED = 20;

    /** One person, in all groups, in a day. */
    private const A_DAY = 20;

    /** Open at once in one group. */
    private const OPEN = 100;

    /** Letters of a link's code: about 130 bits. */
    private const CODE = 22;

    public function __construct(
        private readonly Connection $db,
        private readonly AccessResolver $access,
        private readonly GroupAccess $groups,
        private readonly AuditLog $log,
        private readonly Notifier $notifier,
        private readonly Live $live,
        private readonly RateLimiter $limiter,
    ) {}

    /** May they invite by name? Those who run it, and every member when the group's owner says so. Not into a course's group: the course decides who's in. */
    public function mayInvite(?User $me, Group $group): bool
    {
        if ($me === null || $group->course_id !== null || ! $me->hasVerifiedEmail() || $me->isSuspended() || $me->awaiting_approval_at !== null) {
            return false;
        }

        return $this->groups->canModerate($me, $group) || ($group->members_invite && $this->groups->isMember($me, $group));
    }

    /** The link is for those who run the group only: in many hands nobody would know where somebody came from. */
    public function mayLink(?User $me, Group $group): bool
    {
        return $this->mayInvite($me, $group) && $this->groups->canModerate($me, $group);
    }

    // By name

    /** @return Collection<int, User> whose name or handle begins like this, or one of their names does */
    public function find(User $me, string $term): Collection
    {
        $term = mb_substr(ltrim(trim($term), '@'), 0, 60);
        if (mb_strlen($term) < 2) {
            return collect();
        }
        $like = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';

        return $this->findable($me)->where(fn ($q) => $q->whereLike('handle', mb_strtolower($like))->orWhereLike('display_name', $like))
            ->orderBy('display_name')->orderBy('id')->limit(8)->get(['id', 'handle', 'display_name', 'avatar_path']);
    }

    /** Whether this number is somebody the search above could have found for them: nobody else is picked, by whatever way the number came. */
    public function finds(User $me, int $id): bool
    {
        return $this->findable($me)->whereKey($id)->exists();
    }

    /** @return Builder<User> as for messages: who's here, and neither of the two blocked the other */
    private function findable(User $me): Builder
    {
        return User::query()->active()->people()->fromHere()->arrived()->where('users.id', '!=', $me->id)
            ->whereNotIn('users.id', $this->db->table('user_blocks')->select('blocked_id')->where('blocker_id', $me->id))
            ->whereNotIn('users.id', $this->db->table('user_blocks')->select('blocker_id')->where('blocked_id', $me->id));
    }

    /**
     * What inviting each of them would mean: "add", "asked" (they're in at once), "member", "out" (kept out), "invited",
     * or "cant" for every reason that's theirs.
     *
     * @param  Collection<int, User>  $people
     * @return array<int, array{state: string, at: Carbon|null}>
     */
    public function states(User $me, Group $group, Collection $people): array
    {
        $ids = $people->pluck('id')->all();
        if ($ids === []) {
            return [];
        }
        $runs = $this->groups->canModerate($me, $group);
        $in = GroupMember::query()->where('group_id', $group->id)->whereIn('user_id', $ids)->get()->keyBy('user_id');
        $had = GroupInvite::query()->where('group_id', $group->id)->whereIn('user_id', $ids)->get()->keyBy('user_id');
        $out = [];
        foreach ($ids as $id) {
            $out[(int) $id] = $this->state($runs, $in->get($id), $had->get($id));
        }

        return $out;
    }

    /** @return array{state: string, at: Carbon|null} */
    private function state(bool $runs, ?GroupMember $m, ?GroupInvite $had): array
    {
        return match (true) {
            $m?->state === 'active' => ['state' => 'member', 'at' => null],
            $m?->state === GroupMember::BLOCKED => ['state' => $runs ? 'out' : 'cant', 'at' => null],
            $m !== null => ['state' => $runs ? 'asked' : 'cant', 'at' => $m->created_at], // who asks is for those who run it
            $had === null => ['state' => 'add', 'at' => null],
            $had->ends_at->isFuture() => ['state' => 'invited', 'at' => $had->created_at], // also when they've said no
            $had->answer === GroupInvite::NEVER || $had->noes >= 2 || ($had->answer === GroupInvite::NO && $had->answered_at?->greaterThan(now()->subDays(self::DAYS))) => ['state' => 'cant', 'at' => null],
            default => ['state' => 'add', 'at' => null],
        };
    }

    /**
     * @param  list<int>  $ids
     * @return array{invited: int, in: int, missed: int}
     */
    public function invite(User $me, Group $group, array $ids, ?string $note = null): array
    {
        if (! $this->mayInvite($me, $group)) {
            throw new AuthorizationException;
        }
        $note = trim((string) preg_replace('/[\s\p{C}]+/u', ' ', (string) $note));
        $people = $this->findable($me)->whereKey(array_slice(array_values(array_unique($ids)), 0, self::PICKED))->get();
        $done = ['invited' => 0, 'in' => 0, 'missed' => count(array_unique($ids)) - $people->count()];
        $day = 'group-invites:'.$me->id;
        foreach ($people as $to) {
            if (! $this->access->can($to, 'forum.view', $group)) {
                $done['missed']++;

                continue;
            }
            if ($this->limiter->tooManyAttempts($day, self::A_DAY)) {
                throw ValidationException::withMessages(['who' => trans_choice('forumwright::groups.invite_day', $done['invited'], ['max' => self::A_DAY, 'count' => $done['invited']])]);
            }
            $did = $this->locked($group, function () use ($me, $group, $to, $note): string {
                $m = GroupMember::query()->where('group_id', $group->id)->where('user_id', $to->id)->lockForUpdate()->first();
                $row = GroupInvite::query()->where('group_id', $group->id)->where('user_id', $to->id)->lockForUpdate()->first();
                $state = $this->state($this->groups->canModerate($me, $group), $m, $row)['state'];
                if ($state !== 'add') {
                    return $state;
                }
                if ($this->byName($group)->count() >= self::OPEN) {
                    return 'full';
                }
                ($row ?? new GroupInvite(['group_id' => $group->id, 'user_id' => $to->id]))->forceFill([
                    'invited_by' => $me->id, 'note' => $note === '' ? null : mb_substr($note, 0, self::WORDS), 'link_id' => null, 'ends_at' => now()->addDays(self::DAYS), 'answer' => null, 'answered_at' => null, 'created_at' => now(),
                ])->save();
                $this->log->record($me, 'group.invite', 'group', $group->id, ['member' => $to->id]);

                return 'add';
            });
            if ($did === 'full') {
                throw ValidationException::withMessages(['who' => __('forumwright::groups.invite_full', ['max' => self::OPEN])]);
            }
            if ($did === 'asked') { // they wanted in already, and whoever runs the group wants them
                app(Groups::class)->approve($me, $group, $to);
                $done['in']++;
            } elseif ($did === 'add') {
                $this->limiter->hit($day, 86400);
                $this->notifier->notify($to, self::KIND, $me, detail: (string) $group->id);
                TellInvited::dispatch($group->id, $to->id)->afterCommit();
                $done['invited']++;
            } else {
                $done['missed']++;
            }
        }

        return $done;
    }

    /** @return Builder<GroupInvite> as those who run the group see it: until its date, whatever was answered */
    public function opened(Group $group): Builder
    {
        return GroupInvite::query()->where('group_id', $group->id)->whereNotNull('user_id')->where('ends_at', '>', now());
    }

    /** @return Builder<GroupInvite> those of them they can take back, one by one: not who signed up with the link and hasn't come yet */
    public function byName(Group $group): Builder
    {
        return $this->opened($group)->whereNull('link_id')->whereHas('user', fn ($q) => $q->active()->arrived());
    }

    /** By those who run the group, or whoever sent it. */
    public function takeBack(User $me, Group $group, int $id): void
    {
        $invite = $this->opened($group)->whereKey($id)->first();
        if ($invite === null) {
            return;
        }
        if (! $this->groups->canModerate($me, $group) && $invite->invited_by !== $me->id) {
            throw new AuthorizationException;
        }
        // What they answered is remembered, or taking it back and inviting again would get round a no.
        $invite->answer === null && $invite->noes === 0 ? $invite->delete() : $invite->forceFill(['ends_at' => now()])->save();
        $this->log->record($me, 'group.invite_back', 'group', $group->id, ['member' => $invite->user_id]);
        $this->quiet($group->id, [(int) $invite->user_id]);
    }

    public function membersMayInvite(User $me, Group $group, bool $may): void
    {
        if (! $this->groups->canManage($me, $group) || $group->course_id !== null) {
            throw new AuthorizationException;
        }
        $group->forceFill(['members_invite' => $may])->save();
        $this->log->record($me, $may ? 'group.members_invite' : 'group.members_invite_off', 'group', $group->id);
    }

    // For whoever is invited

    /** The invitation this member can still answer. */
    public function open(User $user, Group $group): ?GroupInvite
    {
        $invite = GroupInvite::query()->where('group_id', $group->id)->where('user_id', $user->id)->whereNull('answer')->where('ends_at', '>', now())->with('by:id,handle,display_name,avatar_path')->first();

        return $invite !== null && $this->holds($invite) && $this->groups->mayRead($user, $group) ? $invite->setRelation('group', $group) : null;
    }

    /** Somebody who just confirmed their address: the group they came for. */
    public function waitingFor(User $user): ?Group
    {
        $invite = GroupInvite::query()->where('user_id', $user->id)->whereNull('answer')->where('ends_at', '>', now())->with('group')->orderByDesc('id')->first();

        return $invite !== null && $invite->group !== null && $this->holds($invite) && $this->groups->mayRead($user, $invite->group) ? $invite->group : null;
    }

    /**
     * Asked again when somebody says yes: may whoever invited them by name still invite? The right may have gone since
     * (members no longer invite, or they're no moderator anymore). The link is the group's own.
     */
    public function senderStillMay(GroupInvite $invite, Group $group): bool
    {
        if ($invite->link_id !== null || $invite->invited_by === null) {
            return true;
        }
        $sender = User::query()->find($invite->invited_by);

        return $sender !== null && $this->mayInvite($sender, $group);
    }

    /** One that came with a link lives as long as that link: switched off, changed or used up, it's over. Its date alone isn't: approving a new account can take a while. */
    private function holds(GroupInvite $invite): bool
    {
        return $invite->link_id === null || GroupInvite::query()->whereKey($invite->link_id)->first()?->isFull() === false;
    }

    /** Nobody is told. $never: this group can't invite them again. */
    public function decline(User $user, Group $group, bool $never = false): void
    {
        $invite = GroupInvite::query()->where('group_id', $group->id)->where('user_id', $user->id)->where('ends_at', '>', now())->first();
        if ($invite === null) {
            return;
        }
        $invite->forceFill(['answer' => $never ? GroupInvite::NEVER : GroupInvite::NO, 'answered_at' => now(), 'noes' => min(2, $invite->noes + ($invite->answer === null ? 1 : 0))])->save();
        $this->quiet($group->id, [$user->id]);
    }

    /** What somebody wrote to them in it: for the site's moderators, who read these words and nothing else. It's also a "never again". */
    public function report(User $user, Group $group): bool
    {
        $invite = GroupInvite::query()->where('group_id', $group->id)->where('user_id', $user->id)->whereNotNull('note')->where('ends_at', '>', now())->first();
        if ($invite === null) {
            return false;
        }
        Report::query()->firstOrCreate(['reporter_id' => $user->id, 'subject_type' => 'invite', 'subject_id' => $invite->id, 'status' => 'open'], ['subject_user_id' => $invite->invited_by, 'reason' => 'other']);
        $this->decline($user, $group, never: true);

        return true;
    }

    /**
     * Inside the lock on the group, as they come in: uses up what they came with. Null: neither an invitation nor a link.
     *
     * @param  bool  $paid  they've paid, so a link that ran out in the meantime doesn't shut them out
     */
    public function use(User $user, Group $group, ?GroupInvite $link = null, bool $paid = false): ?GroupInvite
    {
        $mine = GroupInvite::query()->where('group_id', $group->id)->where('user_id', $user->id)->lockForUpdate()->first();
        $open = $mine !== null && $mine->answer === null && ($paid || $mine->ends_at->isFuture());
        $linkId = $link->id ?? ($open ? $mine->link_id : null);
        $used = $open && $mine->link_id === null ? $mine : null; // somebody asked them by name: that doesn't take a place from the link
        if ($used === null && $linkId !== null) {
            $row = GroupInvite::query()->whereKey($linkId)->where('group_id', $group->id)->whereNull('user_id')->lockForUpdate()->first();
            $good = $row !== null && ! $row->isFull() && ($link === null || $row->ends_at->isFuture());
            if ($good || ($paid && $row !== null)) {
                $row->increment('uses');
                $used = $row;
            }
        }
        if ($used !== null || $paid) {
            $mine?->delete();
        }

        return $used;
    }

    /** They came in or asked to by themselves: whatever they answered before is over. */
    public function settle(User $user, Group $group): void
    {
        GroupInvite::query()->where('group_id', $group->id)->where('user_id', $user->id)->delete();
        $this->quiet($group->id, [$user->id]);
    }

    /** Whoever invited them hears that they came, as long as they're still in the group themselves. */
    public function came(User $user, Group $group, GroupInvite $by): void
    {
        $this->quiet($group->id, [$user->id]);
        $host = $by->invited_by === null ? null : User::query()->find($by->invited_by);
        if ($host !== null && $this->groups->isMember($host, $group)) {
            $this->notifier->notify($host, GroupNews::KIND, $user, detail: $group->id.':came');
        }
    }

    /** They aren't in the group anymore: what they sent and nobody has answered ends. The link stays, it's the group's. */
    public function senderLeft(int $userId, ?int $groupId = null): void
    {
        $sent = GroupInvite::query()->where('invited_by', $userId)->when($groupId !== null, fn ($q) => $q->where('group_id', $groupId))->whereNotNull('user_id')->whereNull('answer')->whereNull('link_id')->get(['id', 'group_id', 'user_id']);
        foreach ($sent->groupBy('group_id') as $group => $some) {
            GroupInvite::query()->whereKey($some->modelKeys())->delete();
            $this->quiet((int) $group, array_values($some->pluck('user_id')->map(fn ($id) => (int) $id)->all()));
        }
    }

    // The link

    public function link(Group $group): ?GroupInvite
    {
        return GroupInvite::query()->where('group_id', $group->id)->whereNull('user_id')->first();
    }

    /** Whether somebody could come in with it right now. */
    public function linkIsOn(?GroupInvite $link): bool
    {
        return $link !== null && $link->ends_at->isFuture() && ! $link->isFull();
    }

    /** To send around. Null when it can't be read: the site's key (APP_KEY) isn't the one it was made with. The link goes on working. */
    public function url(GroupInvite $link): ?string
    {
        try {
            return route('forumwright.invite', Crypt::decryptString((string) $link->code));
        } catch (DecryptException) {
            return null;
        }
    }

    /** A new one: the old link ends, and with it what people who signed up with it still had. */
    public function newLink(User $me, Group $group, Carbon $ends, ?int $max): GroupInvite
    {
        $this->mustLink($me, $group);

        return $this->locked($group, function () use ($me, $group, $ends, $max): GroupInvite {
            $this->endLink($group);
            $code = Str::random(self::CODE);
            $link = GroupInvite::query()->create(['group_id' => $group->id, 'invited_by' => $me->id, 'code_hash' => hash('sha256', $code), 'code' => Crypt::encryptString($code), 'ends_at' => $ends, 'max_uses' => $max]);
            $this->log->record($me, 'group.link_on', 'group', $group->id);

            return $link;
        });
    }

    /** Until when, and for how many. The address stays the same. */
    public function changeLink(User $me, Group $group, ?Carbon $ends, int|false|null $max): void
    {
        $this->mustLink($me, $group);
        $link = $this->link($group);
        if ($link !== null) {
            $link->forceFill(array_filter(['ends_at' => $ends], fn ($v) => $v !== null) + ($max === false ? [] : ['max_uses' => $max]))->save();
            $this->log->record($me, 'group.link_change', 'group', $group->id);
        }
    }

    public function linkOff(User $me, Group $group): void
    {
        $this->mustLink($me, $group);
        if ($this->locked($group, fn (): bool => $this->endLink($group))) {
            $this->log->record($me, 'group.link_off', 'group', $group->id);
        }
    }

    /** @return Carbon the date somebody picked, to its end on their own clock: the dialog says it back to them */
    public static function until(string $date, User $me): Carbon
    {
        return app(Zones::class)->dayEnds($date, $me);
    }

    private function endLink(Group $group): bool
    {
        $link = $this->link($group);
        if ($link === null) {
            return false;
        }
        $with = GroupInvite::query()->where('link_id', $link->id)->whereNotNull('user_id');
        $ids = (clone $with)->pluck('user_id')->map(fn ($id) => (int) $id)->all();
        $with->delete();
        $link->delete();
        $this->db->afterCommit(fn () => $this->quiet($group->id, array_values($ids)));

        return true;
    }

    /** What an address /i/… leads to. Null: it never was one, or it has ended. */
    public function byCode(string $code): ?GroupInvite
    {
        if (preg_match('/^[A-Za-z0-9]{'.self::CODE.'}$/D', $code) !== 1) {
            return null;
        }
        $link = GroupInvite::query()->where('code_hash', hash('sha256', $code))->with(['group', 'by:id,handle,display_name,avatar_path'])->first();

        return $this->linkIsOn($link) && $link->group !== null && $link->group->course_id === null ? $link : null;
    }

    /**
     * On their account from now on, not in the browser: people open the email that confirms their address on another device, a
     * new account may wait for a yes, and a payment comes back by itself. It counts when they join.
     */
    public function keep(User $user, GroupInvite $link): void
    {
        $who = ['group_id' => $link->group_id, 'user_id' => $user->id];
        $new = ['invited_by' => $link->invited_by, 'link_id' => $link->id, 'ends_at' => now()->addDays(self::DAYS), 'created_at' => now(), 'updated_at' => now()];
        $added = $this->db->table('group_invites')->insertOrIgnore($who + $new)
            ?: $this->db->table('group_invites')->where($who)->whereNull('answer')->where('ends_at', '<=', now())->update($new + ['note' => null]); // one from before that ran out
        if ($added > 0 && $link->by !== null) {
            $this->notifier->notify($user, self::KIND, $link->by, detail: (string) $link->group_id);
        }
    }

    // Once a day

    /** Ended a while ago. Kept: "never", since that has no end, and a no as long as it counts. */
    public function prune(): void
    {
        $old = fn () => GroupInvite::query()->where('ends_at', '<', now()->subDays(self::DAYS))
            ->whereNotIn('id', $this->db->table('reports')->select('subject_id')->where('subject_type', 'invite')->where('status', 'open'))
            ->where(fn ($q) => $q->whereNull('answer')->orWhere(fn ($q) => $q->where('answer', GroupInvite::NO)->where('noes', '<', 2)->where('answered_at', '<', now()->subYear())));
        do {
            $ids = $old()->limit(500)->pluck('id')->all();
            GroupInvite::query()->whereKey($ids)->delete();
        } while (count($ids) === 500);
        // The line in the bell goes with it, the day it ended.
        GroupInvite::query()->whereNotNull('user_id')->whereNull('answer')->whereBetween('ends_at', [now()->subDays(2), now()])->select(['id', 'group_id', 'user_id'])
            ->chunkById(200, fn (Collection $some) => $some->groupBy('group_id')->each(fn (Collection $of, int $group) => $this->quiet($group, array_values($of->pluck('user_id')->map(fn ($id) => (int) $id)->all()))));
    }

    /** @param list<int> $userIds whose line about an invitation into this group goes */
    private function quiet(int $groupId, array $userIds): void
    {
        $lines = MemberNotification::query()->where('kind', self::KIND)->where('detail', (string) $groupId)->whereIn('user_id', $userIds);
        foreach ((clone $lines)->pluck('user_id')->unique() as $id) {
            (clone $lines)->where('user_id', $id)->delete();
            $this->live->user((int) $id);
        }
    }

    private function mustLink(User $me, Group $group): void
    {
        if (! $this->mayLink($me, $group)) {
            throw new AuthorizationException;
        }
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $do
     * @return T
     */
    private function locked(Group $group, Closure $do): mixed
    {
        return $this->db->transaction(function () use ($group, $do): mixed {
            if ($this->db->table('groups')->where('id', $group->id)->whereNull('deleting_at')->lockForUpdate()->value('id') === null) {
                throw new AuthorizationException(__('forumwright::groups.gone')); // deleted while this waited
            }

            return $do();
        }, 3);
    }
}
