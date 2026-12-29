<?php

namespace Forumwright\Joining;

use Forumwright\Access\AuditLog;
use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * What members answered when they joined. Everything that reads or deletes them goes through here: only who may say yes to
 * new members reads them, and each member their own. They're on no profile, in no search and in nothing the AI helper gets.
 *
 * @phpstan-import-type Answer from Questions
 *
 * @phpstan-type Kept array{answers: list<Answer>, spared: string|null, at: Carbon|null, until: Carbon}
 */
final class Answers
{
    /** Set while there may be any: without it nothing looks for them, on no page. */
    public const KEPT = 'joining.answers_kept';

    /** Who may read them. The same as who says yes to new members. */
    public const READERS = 'moderate.members';

    /** Days they're kept after a yes, and as long at most while nobody has decided. */
    public const DAYS = 365;

    /** Days after a no. */
    public const DAYS_TURNED_AWAY = 30;

    private const CHUNK = 500;

    public function __construct(private readonly Settings $settings, private readonly AuditLog $log) {}

    public function any(): bool
    {
        return (bool) $this->settings->get(self::KEPT, false);
    }

    /**
     * @param  list<Answer>  $answers  from Questions::check()
     * @param  string|null  $spared  why they weren't asked what others are: without it, no answers would look like a fault
     */
    public function keep(User $user, array $answers, ?string $spared = null): void
    {
        if ($answers === [] && $spared === null) {
            return;
        }
        $now = Carbon::now();
        DB::table('joining_answers')->upsert([['user_id' => $user->id, 'answers' => json_encode($answers, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), 'spared' => $spared, 'created_at' => $now, 'delete_at' => $now->copy()->addDays(self::DAYS)]], ['user_id'], ['answers', 'spared', 'created_at', 'delete_at']);
        $this->settings->set(self::KEPT, true); // after the row, always: see prune()
    }

    /**
     * Those of these members that this person may read. One query for all of them, and none when there are no answers.
     *
     * @param  array<int>  $ids
     * @return array<int, Kept>
     */
    public function read(?User $viewer, array $ids): array
    {
        if ($viewer === null || ! $this->any()) {
            return [];
        }
        $may = $viewer->can(self::READERS) ? $ids : array_intersect($ids, [$viewer->id]);

        return $may === [] ? [] : DB::table('joining_answers')->whereIn('user_id', $may)->where('delete_at', '>', now())->get()
            ->mapWithKeys(fn (object $r): array => [(int) $r->user_id => ['answers' => self::decode($r->answers), 'spared' => $r->spared, 'at' => $r->created_at === null ? null : Carbon::parse($r->created_at), 'until' => Carbon::parse($r->delete_at)]])->all();
    }

    /** @return Kept|null */
    public function of(?User $viewer, User $member): ?array
    {
        return $this->read($viewer, [(int) $member->id])[(int) $member->id] ?? null;
    }

    /** How many answered since then, for the owner's page. */
    public function since(Carbon $day): int
    {
        return $this->any() ? DB::table('joining_answers')->whereNull('spared')->where('created_at', '>=', $day)->count() : 0;
    }

    /** @return list<Answer> anything that isn't an answer is left out */
    public static function decode(mixed $json): array
    {
        $out = [];
        $all = is_string($json) ? json_decode($json, true) : null;
        foreach (is_array($all) ? $all : [] as $a) {
            if (is_array($a) && is_string($a['q'] ?? null) && isset(Questions::KINDS[$a['kind'] ?? ''])) {
                $v = $a['a'] ?? null;
                $out[] = ['kind' => $a['kind'], 'q' => $a['q'], 'a' => is_array($v) ? array_values(array_filter($v, is_string(...))) : (is_string($v) || is_bool($v) ? $v : null)];
            }
        }

        return $out;
    }

    /** The team doesn't need them anymore. The log says that, and never what was in them. */
    public function delete(User $actor, User $member): void
    {
        if (! $actor->can(self::READERS)) {
            throw new AuthorizationException;
        }
        if (DB::table('joining_answers')->where('user_id', $member->id)->delete() > 0) {
            $this->log->record($actor, 'member.answers_delete', 'user', $member->id);
        }
    }

    /** Somebody said yes or no, or took it back: from then on the days count. Called for every change of a member. */
    public function decided(User $user): void
    {
        if (! $user->wasChanged(['awaiting_approval_at', 'suspended_at']) || ! $this->any()) {
            return;
        }
        $waits = $user->awaiting_approval_at !== null;
        if (! $waits && ! $user->wasChanged('awaiting_approval_at')) {
            return; // somebody who was in already is suspended, or back: that's no answer to their joining
        }
        $row = fn () => DB::table('joining_answers')->where('user_id', $user->id);
        $from = $waits && $user->suspended_at === null ? $row()->value('created_at') : null; // undecided (again)
        $row()->update(['delete_at' => Carbon::parse($from ?? now())->addDays($waits && $user->suspended_at !== null ? self::DAYS_TURNED_AWAY : self::DAYS)]);
    }

    /** Once a day: those whose time is over, a few hundred at a time. */
    public function prune(float $until): void
    {
        if (! $this->any()) {
            return;
        }
        do {
            $ids = DB::table('joining_answers')->where('delete_at', '<=', now())->orderBy('delete_at')->limit(self::CHUNK)->pluck('user_id')->all();
            DB::table('joining_answers')->whereIn('user_id', $ids)->where('delete_at', '<=', now())->delete();
        } while (count($ids) === self::CHUNK && microtime(true) < $until);
        if (! DB::table('joining_answers')->exists()) {
            $this->settings->forget(self::KEPT);
            if (DB::table('joining_answers')->count() > 0) { // somebody joined in between
                $this->settings->set(self::KEPT, true);
            }
        }
    }
}
