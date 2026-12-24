<?php

namespace Forumwright\Networks;

use Forumwright\Access\AuditLog;
use Forumwright\Federation\Bluesky;
use Forumwright\Groups\Posting;
use Forumwright\Members\Anonymizer;
use Forumwright\Models\Post;
use Forumwright\Models\Reply;
use Forumwright\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** People who wrote from another network: they have no account here, so a moderator can block them and remove what they wrote. */
final class Outsiders
{
    /** How many posts are removed in one go, and how many people forgotten; the rest follows. */
    private const AT_ONCE = 200;

    /** Forgetting stops after this long: a shared host ends the whole run at 30. */
    private const SECONDS = 10;

    /** Days a yes is kept for someone of whom nothing is left here. */
    public const KNOWN = 90;

    public function __construct(private readonly Posting $posting, private readonly Anonymizer $anonymizer, private readonly AuditLog $log) {}

    public static function may(?User $user): bool
    {
        return $user !== null && $user->can('moderate.members');
    }

    /** @return object|null who they are there; null for a member of this community */
    public function person(int $userId): ?object
    {
        return DB::table('fed_remote_actors')->where('user_id', $userId)->first(['id', 'user_id', 'domain', 'handle', 'name', 'profile_url', 'blocked_at', 'created_at']);
    }

    /** @return array{user: User, network: string, name: string, url: ?string, blocked: bool, may: bool}|null what their card says */
    public function card(int $userId, ?User $viewer): ?array
    {
        $p = $this->person($userId);
        $user = $p === null ? null : User::query()->find($userId);
        if ($p === null || $user === null) {
            return null;
        }
        $network = match (true) {
            isset(Networks::ALL[$p->domain]) => $p->domain,
            $p->domain === Bluesky::DOMAIN => 'bluesky',
            default => 'fediverse',
        };

        return ['user' => $user, 'network' => $network, 'name' => $network === 'fediverse' ? $p->domain : Networks::name($network),
            'url' => str_starts_with((string) $p->profile_url, 'https://') ? $p->profile_url : null, 'blocked' => $p->blocked_at !== null, 'may' => self::may($viewer)];
    }

    /**
     * A moderator said yes to something of theirs before (or it was fine without one). For people from other networks
     * that's kept with the person, or it would go when what they wrote is deleted.
     */
    public static function approved(User $user, ?Reply $besides = null): bool
    {
        if (! $user->isFromHere()) {
            return DB::table('fed_remote_actors')->where('id', $user->fed_remote_actor_id)->whereNull('blocked_at')->whereNotNull('approved_at')->exists();
        }

        return DB::table('replies')->where('user_id', $user->id)->whereNull('hidden_at')->when($besides !== null, fn ($q) => $q->where('id', '<>', $besides?->id))->exists() || DB::table('posts')->where('user_id', $user->id)->whereNull('hidden_at')->exists();
    }

    /** Something of theirs is shown: the next one doesn't wait. Written once a day at most. */
    public static function letIn(int $userId): void
    {
        DB::table('fed_remote_actors')->where('user_id', $userId)->whereNull('blocked_at')->where(fn ($q) => $q->whereNull('approved_at')->orWhere('approved_at', '<', now()->subDay()))->update(['approved_at' => now()]);
    }

    /** A moderator removed something of theirs as spam: the next one waits again. */
    public static function doubt(int $userId): void
    {
        DB::table('fed_remote_actors')->where('user_id', $userId)->update(['approved_at' => null]);
    }

    /** Nothing of theirs is taken any more. */
    public function block(User $moderator, int $userId, bool $on): void
    {
        $this->check($moderator);
        if (DB::table('fed_remote_actors')->where('user_id', $userId)->update(['blocked_at' => $on ? now() : null, 'approved_at' => null, 'updated_at' => now()]) > 0) {
            $this->log->record($moderator, $on ? 'outsider.block' : 'outsider.unblock', 'user', $userId);
        }
    }

    /** Everything they wrote here goes. Each one's place in a conversation stays, without the words. */
    public function removeAll(User $moderator, int $userId): void
    {
        $this->check($moderator);
        if ($this->person($userId) !== null) {
            $this->log->record($moderator, 'outsider.remove_all', 'user', $userId);
            self::doubt($userId);
            $this->remove($userId);
        }
    }

    public function remove(int $userId): void
    {
        $left = self::AT_ONCE;
        foreach ([Reply::class => ['author', 'post'], Post::class => ['author']] as $model => $with) {
            $rows = $model::query()->with($with)->where('user_id', $userId)->whereNotNull('fed_object')
                ->where(fn ($q) => $q->whereNull('hidden_reason')->orWhere('hidden_reason', '<>', 'deleted by author'))->orderBy('id')->limit($left)->get();
            foreach ($rows as $row) {
                $this->posting->importDelete($row);
            }
            $left -= $rows->count();
            if ($left <= 0) {
                dispatch(fn () => app(self::class)->remove($userId));

                return;
            }
        }
    }

    /**
     * Someone of whom nothing is left here is forgotten: name, number there and all. Every hour, a few at a time: after a
     * year in the fediverse there can be thousands on the first day. Rather one too many kept than a follower lost.
     */
    public function tidy(): void
    {
        [$until, $left, $last] = [microtime(true) + self::SECONDS, self::AT_ONCE, 0];
        do {
            $rows = $this->nothingLeft()->where('id', '>', $last)->orderBy('id')->limit(self::AT_ONCE)->get(['id', 'user_id']);
            if ($rows->isEmpty()) {
                return; // one query, on every site that has nobody to forget
            }
            $muted = DB::table('member_mutes')->where('kind', 'person')->whereIn('value', $rows->pluck('user_id')->filter()->map(fn ($id) => (string) $id)->all())->pluck('value')->all();
            foreach ($rows as $row) {
                $last = (int) $row->id;
                if (in_array((string) $row->user_id, $muted, true)) {
                    continue; // whoever muted them doesn't want to read them next time either
                }
                if ($left-- <= 0 || microtime(true) > $until) {
                    return;
                }
                rescue(fn () => $this->forget($row)); // the next hour tries again, and the others get their turn
            }
        } while ($rows->count() === self::AT_ONCE);
    }

    /** Looked at once more under a lock: they may be writing at this very moment. All of it or nothing, or a name could stay that nobody looks for again. */
    private function forget(object $row): void
    {
        DB::transaction(function () use ($row): void {
            DB::table('fed_remote_actors')->where('id', $row->id)->lockForUpdate()->first(['id']);
            if (! $this->nothingLeft()->where('id', $row->id)->exists()) {
                return;
            }
            DB::table('fed_remote_actors')->where('id', $row->id)->delete();
            $user = $row->user_id === null ? null : User::query()->find($row->user_id);
            if ($user !== null) {
                $this->anonymizer->anonymize($user);
            }
        }, attempts: 3);
    }

    /**
     * Nothing they wrote, nobody who follows anybody, and nobody here who blocked them. Someone a moderator blocked is
     * kept, or the block would end with it, and so is someone who was erased here, or their next message would bring them
     * back. Someone a moderator said yes to is known a while longer: threads get deleted, and their next message
     * shouldn't wait again. The day covers what's still on its way: whoever writes or follows is looked up again first.
     */
    private function nothingLeft(): Builder
    {
        $has = fn (string $table, string $column = 'user_id') => DB::table($table)->selectRaw('1')->whereColumn($table.'.'.$column, 'fed_remote_actors.user_id');
        $wrote = fn (string $table) => $has($table)->where(fn ($q) => $q->whereNull('hidden_reason')->orWhere('hidden_reason', '<>', 'deleted by author'));

        return DB::table('fed_remote_actors')->whereNull('blocked_at')->where('updated_at', '<', now()->subDay())->where('uri_hash', '<>', hash('sha256', Bluesky::BRIDGE))
            ->where(fn ($q) => $q->whereNull('approved_at')->orWhere('approved_at', '<', now()->subDays(self::KNOWN)))
            ->whereNotExists(DB::table('fed_followers')->selectRaw('1')->whereColumn('fed_followers.remote_actor_id', 'fed_remote_actors.id'))
            ->whereNotExists(DB::table('users')->selectRaw('1')->whereColumn('users.id', 'fed_remote_actors.user_id')->whereNotNull('users.anonymized_at')) // erased here: the row is what keeps them out
            ->whereNotExists($wrote('replies'))->whereNotExists($wrote('posts'))->whereNotExists($has('reactions'))->whereNotExists($has('votes'))
            ->whereNotExists($has('follows', 'followee_id'))->whereNotExists($has('follows', 'follower_id'))->whereNotExists($has('user_blocks', 'blocked_id'))
            ->whereNotExists($has('reports', 'subject_user_id')->where('status', 'open'));
    }

    private function check(User $moderator): void
    {
        if (! self::may($moderator)) {
            throw new AuthorizationException;
        }
    }
}
