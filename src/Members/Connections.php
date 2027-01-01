<?php

namespace Forumwright\Members;

use Forumwright\Access\NotYet;
use Forumwright\Helper\Setup;
use Forumwright\Models\Connection as Link;
use Forumwright\Models\ConnectionLabel;
use Forumwright\Models\User;
use Forumwright\Notifications\Notifier;
use Forumwright\Settings\Settings;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Connections: two-way relationships with a label, beside the one-way follows. A member asks ("Add friend",
 * "Add as colleague"), the other accepts (and may pick a better label) or declines without the asker being told.
 * Admins can also set a label between two members (Manager) or on one member (a department), which members
 * can't change or remove themselves.
 *
 * One row per pair (the lower id first, unique), so two tabs or a double click can't connect twice. Blocks are
 * read straight from their table, as Blocks itself removes connections when someone blocks.
 */
final class Connections
{
    private const LABELS = 'forumwright:connection_labels';

    /** @var array<int, list<int>> member id => accepted connections' ids, for this request */
    private array $ids = [];

    /** @var Collection<int, ConnectionLabel>|null */
    private ?Collection $labels = null;

    public function __construct(private readonly Connection $db, private readonly Settings $settings, private readonly Notifier $notifier) {}

    public function enabled(): bool
    {
        return (bool) $this->settings->get('connections.enabled', true);
    }

    /** @return Collection<int, ConnectionLabel> every label by id, in the admin's order (cached until one changes) */
    public function labels(): Collection
    {
        return $this->labels ??= ConnectionLabel::hydrate(Cache::rememberForever(self::LABELS,
            fn () => ConnectionLabel::query()->orderBy('position')->orderBy('id')->get()->map(fn (ConnectionLabel $l) => $l->getAttributes())->all()))
            ->keyBy('id')->toBase();
    }

    /** A label was added, changed or removed: read them again. */
    public function flush(): void
    {
        Cache::forget(self::LABELS);
        $this->labels = null;
    }

    /** @return Collection<int, ConnectionLabel> the labels members ask each other for */
    public function askable(): Collection
    {
        return $this->labels()->where('kind', 'ask');
    }

    /** @return Collection<int, ConnectionLabel> the labels two members can have (asked, or set by admins) */
    public function pairLabels(): Collection
    {
        return $this->labels()->where('kind', '!=', 'member');
    }

    /** The feed filter and the chat dock's word for connections: "Friends" when Friend is the only label to ask for. */
    public function word(): string
    {
        $ask = $this->askable();

        return $ask->count() === 1 ? (string) $ask->first()?->plural : __('forumwright::connections.connections');
    }

    public function between(User $a, User $b): ?Link
    {
        [$lo, $hi] = $this->pair($a->id, $b->id);

        return Link::query()->where('user_id', $lo)->where('other_id', $hi)->first();
    }

    public function connected(?User $a, ?User $b): bool
    {
        return $a !== null && $b !== null && ! $a->is($b) && in_array($b->id, $this->connectedIds($a), true);
    }

    /** Why this member can't ask that one to connect, or null when they can. */
    public function whyNot(User $from, User $to): ?string
    {
        return match (true) {
            ! $this->enabled() || $this->askable()->isEmpty() => __('forumwright::connections.off'),
            $from->is($to) => __('forumwright::connections.not_self'),
            ! $from->hasVerifiedEmail() || ! $from->can('member.connect') => app(NotYet::class)->say($from, 'member.connect'),
            $to->anonymized_at !== null || $to->isSuspended() || $to->email_verified_at === null || ! $to->isFromHere(), app(Setup::class)->is($to) => __('forumwright::connections.not_available'),
            $this->blocked($from, $to) => __('forumwright::connections.not_available'),
            default => null,
        };
    }

    /**
     * Ask to connect with a label. Asking someone who already asked you accepts their request (with your label).
     * Asking again while yours waits changes the label you asked for.
     */
    public function request(User $from, User $to, ConnectionLabel $label): Link
    {
        if (($why = $this->whyNot($from, $to)) !== null) {
            throw new \DomainException($why);
        }
        if ($label->kind !== 'ask') {
            throw new \DomainException(__('forumwright::connections.label_not_askable'));
        }
        $existing = $this->between($from, $to);
        if ($existing !== null && $existing->status === 'pending' && $existing->requested_by === $to->id) {
            $this->accept($from, $to, $label);

            return $existing->refresh();
        }
        if ($existing !== null && $existing->isAccepted()) {
            return $existing; // already connected: changing a label is removing and asking again
        }
        [$lo, $hi] = $this->pair($from->id, $to->id);
        $added = $this->db->table('connections')->insertOrIgnore(['user_id' => $lo, 'other_id' => $hi, 'label_id' => $label->id, 'status' => 'pending',
            'requested_by' => $from->id, 'created_at' => now(), 'updated_at' => now()]);
        if ($added === 0) {
            Link::query()->where('user_id', $lo)->where('other_id', $hi)->where('status', 'pending')->where('requested_by', $from->id)
                ->update(['label_id' => $label->id, 'updated_at' => now()]);
        } else {
            $this->notifier->notify($to, 'connect_request', $from);
        }

        return Link::query()->where('user_id', $lo)->where('other_id', $hi)->firstOrFail();
    }

    /** Accept what they asked, optionally as another label ("Colleague, not Friend"). */
    public function accept(User $me, User $them, ?ConnectionLabel $as = null): bool
    {
        if ($as !== null && $as->kind !== 'ask') {
            throw new \DomainException(__('forumwright::connections.label_not_askable'));
        }
        [$lo, $hi] = $this->pair($me->id, $them->id);
        $done = Link::query()->where('user_id', $lo)->where('other_id', $hi)->where('status', 'pending')->where('requested_by', $them->id)
            ->update(array_filter(['status' => 'accepted', 'accepted_at' => now(), 'updated_at' => now(), 'label_id' => $as?->id]));
        if ($done === 0) {
            return false;
        }
        $this->forgetIds($me, $them);
        $this->notifier->notify($them, 'connect_accept', $me);

        return true;
    }

    /** Decline what they asked, or take back what you asked. Nobody is told. */
    public function withdraw(User $me, User $them): bool
    {
        [$lo, $hi] = $this->pair($me->id, $them->id);

        return Link::query()->where('user_id', $lo)->where('other_id', $hi)->where('status', 'pending')->delete() > 0;
    }

    /** Remove a connection (either side may). A label an admin set stays: only admins change it. */
    public function remove(User $me, User $them): bool
    {
        $link = $this->between($me, $them);
        if ($link === null || ($this->labels()->get($link->label_id)?->kind === 'admin')) {
            return false;
        }
        $link->delete();
        $this->forgetIds($me, $them);

        return true;
    }

    /** Admins: set what two members are to each other (any pair label), already accepted. $subject is who the label names. */
    public function adminSet(User $a, User $b, ConnectionLabel $label, ?User $subject = null): Link
    {
        if (! $label->isPair() || $a->is($b)) {
            throw new \DomainException(__('forumwright::connections.label_not_pair'));
        }
        if ($this->blocked($a, $b)) { // a block removes the connection (cut()): nobody puts it back over their head
            throw new \DomainException(__('forumwright::connections.blocked_pair'));
        }
        [$lo, $hi] = $this->pair($a->id, $b->id);
        $this->db->table('connections')->upsert([['user_id' => $lo, 'other_id' => $hi, 'label_id' => $label->id, 'status' => 'accepted',
            'requested_by' => null, 'subject_id' => $label->reverse_name ? ($subject->id ?? $a->id) : null, 'accepted_at' => now(), 'created_at' => now(), 'updated_at' => now()]],
            ['user_id', 'other_id'], ['label_id', 'status', 'requested_by', 'subject_id', 'accepted_at', 'updated_at']);
        $this->forgetIds($a, $b);

        return Link::query()->where('user_id', $lo)->where('other_id', $hi)->firstOrFail();
    }

    public function adminRemove(User $a, User $b): void
    {
        [$lo, $hi] = $this->pair($a->id, $b->id);
        Link::query()->where('user_id', $lo)->where('other_id', $hi)->delete();
        $this->forgetIds($a, $b);
    }

    /** When either blocks the other: the connection and any request go. */
    public function cut(User $a, User $b): void
    {
        $this->adminRemove($a, $b);
    }

    /** @return list<int> the members this one is connected with (accepted), once per request */
    public function connectedIds(User $user): array
    {
        return $this->ids[$user->id] ??= $this->db->table('connections')->where('status', 'accepted')
            ->where(fn ($q) => $q->where('user_id', $user->id)->orWhere('other_id', $user->id))
            ->get(['user_id', 'other_id'])->map(fn ($r) => (int) ($r->user_id === $user->id ? $r->other_id : $r->user_id))->values()->all();
    }

    /** @return array<int, int> label id => how many accepted connections this member has with it (one query) */
    public function counts(User $user): array
    {
        return $this->db->table('connections')->where('status', 'accepted')
            ->where(fn ($q) => $q->where('user_id', $user->id)->orWhere('other_id', $user->id))
            ->groupBy('label_id')->selectRaw('label_id, count(*) as n')->pluck('n', 'label_id')->map(fn ($n) => (int) $n)->all();
    }

    /** @return array{count: int, people: Collection<int, User>} connections the viewer and this member share (three shown) */
    public function mutual(User $viewer, User $user): array
    {
        $shared = array_values(array_intersect($this->connectedIds($viewer), $this->connectedIds($user)));
        $people = $shared === [] ? collect() : User::query()->active()->whereIn('id', array_slice($shared, 0, 3))->get(['id', 'handle', 'display_name', 'avatar_path']);

        return ['count' => count($shared), 'people' => $people];
    }

    /**
     * The members connected with this one, newest first, for a profile tab; each carries connection_label and
     * connection_subject so the page can name what they are to this member.
     *
     * @return Builder<User>
     */
    public function people(User $user, ?ConnectionLabel $label = null): Builder
    {
        $id = (int) $user->id;

        return User::query()->active()
            ->join('connections', fn ($j) => $j->where('connections.status', 'accepted')
                ->where(fn ($q) => $q->where(fn ($q) => $q->where('connections.user_id', $id)->whereColumn('connections.other_id', 'users.id'))
                    ->orWhere(fn ($q) => $q->where('connections.other_id', $id)->whereColumn('connections.user_id', 'users.id'))))
            ->when($label !== null, fn ($q) => $q->where('connections.label_id', $label?->id))
            ->select(['users.id', 'users.handle', 'users.display_name', 'users.avatar_path', 'users.bio', 'users.last_seen_at', 'users.online_to', 'users.show_online',
                'connections.id as connection_id', 'connections.label_id as connection_label', 'connections.subject_id as connection_subject'])
            ->orderByDesc('connections.accepted_at')->orderByDesc('connections.id');
    }

    /** @return Collection<int, Link> requests waiting for this member's answer, newest first, with who asked */
    public function incoming(User $user, int $limit = 20): Collection
    {
        return Link::query()->where('status', 'pending')->where('requested_by', '!=', $user->id)
            ->where(fn ($q) => $q->where('user_id', $user->id)->orWhere('other_id', $user->id))
            ->latest('id')->limit($limit)->get();
    }

    public function incomingCount(User $user): int
    {
        return Link::query()->where('status', 'pending')->where('requested_by', '!=', $user->id)
            ->where(fn ($q) => $q->where('user_id', $user->id)->orWhere('other_id', $user->id))->count();
    }

    /** @return Collection<int, Link> what this member asked that's still waiting */
    public function outgoing(User $user, int $limit = 20): Collection
    {
        return Link::query()->where('status', 'pending')->where('requested_by', $user->id)->latest('id')->limit($limit)->get();
    }

    /** May the viewer see that this member is online right now (their choice: everyone, their connections, nobody)? */
    public function seesOnline(?User $viewer, User $user): bool
    {
        return match (true) {
            $viewer !== null && $viewer->is($user) => true,
            $user->online_to === 'everyone' => $user->show_online,
            $user->online_to === 'connections' => $this->connected($viewer, $user),
            default => false,
        };
    }

    /** @return Collection<int, ConnectionLabel> the labels admins gave this member (a department) */
    public function memberLabels(User $user): Collection
    {
        $ids = $this->db->table('member_labels')->where('user_id', $user->id)->pluck('label_id')->map(fn ($id) => (int) $id)->all();

        return $this->labels()->only($ids)->where('kind', 'member')->values();
    }

    /** @param  list<int>  $labelIds */
    public function setMemberLabels(User $user, array $labelIds): void
    {
        $keep = $this->labels()->only($labelIds)->where('kind', 'member')->keys()->all();
        $this->db->transaction(function () use ($user, $keep) {
            $this->db->table('member_labels')->where('user_id', $user->id)->whereNotIn('label_id', $keep ?: [0])->delete();
            $this->db->table('member_labels')->insertOrIgnore(array_map(fn ($id) => ['user_id' => $user->id, 'label_id' => $id, 'created_at' => now(), 'updated_at' => now()], $keep));
        });
    }

    /** @return array{0: int, 1: int} */
    private function pair(int $a, int $b): array
    {
        return $a < $b ? [$a, $b] : [$b, $a];
    }

    private function forgetIds(User $a, User $b): void
    {
        unset($this->ids[$a->id], $this->ids[$b->id]);
    }

    private function blocked(User $a, User $b): bool
    {
        return $this->db->table('user_blocks')
            ->where(fn ($q) => $q->where('blocker_id', $a->id)->where('blocked_id', $b->id))
            ->orWhere(fn ($q) => $q->where('blocker_id', $b->id)->where('blocked_id', $a->id))
            ->exists();
    }
}
