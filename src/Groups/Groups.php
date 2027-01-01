<?php

namespace Forumwright\Groups;

use Forumwright\Access\AccessResolver;
use Forumwright\Access\AuditLog;
use Forumwright\Access\NotYet;
use Forumwright\Members\RetiredHandles;
use Forumwright\Models\Group;
use Forumwright\Models\GroupInvite;
use Forumwright\Models\GroupMember;
use Forumwright\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Connection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Creating groups and everything about membership. Member counts only move when a row really changed. */
final class Groups
{
    public function __construct(
        private readonly Connection $db,
        private readonly AccessResolver $access,
        private readonly GroupAccess $groups,
        private readonly AuditLog $log,
        private readonly GroupNews $news,
    ) {}

    /** @param array{name: string, tagline?: string|null, about?: string|null, rules?: string|null, category?: string|null, color?: string|null, visibility?: string, join_question?: string|null} $data */
    public function create(User $owner, array $data): Group
    {
        if (! $this->access->can($owner, 'group.create')) {
            throw new AuthorizationException(app(NotYet::class)->say($owner, 'group.create'));
        }
        $base = Str::slug(Str::limit($data['name'], 50, '')) ?: 'group';
        $slug = $base;
        for ($i = 2; Group::query()->where('slug', $slug)->exists() || RetiredHandles::has($slug) || in_array($slug, ['new', 'g', 'groups', 'pictures'], true); $i++) {
            $slug = $base.'-'.$i;
        }

        return $this->db->transaction(function () use ($owner, $data, $slug) {
            $group = Group::query()->create([
                'slug' => $slug, 'name' => $data['name'], 'tagline' => $data['tagline'] ?? null, 'about' => $data['about'] ?? null,
                'rules' => $data['rules'] ?? null, 'category' => $data['category'] ?? null, 'color' => $data['color'] ?? '#1e3a8a',
                'visibility' => ($data['visibility'] ?? 'public') === Group::PRIVATE ? Group::PRIVATE : Group::PUBLIC,
                'join_question' => $data['join_question'] ?? null, 'created_by' => $owner->id,
            ]);
            GroupMember::query()->create(['group_id' => $group->id, 'user_id' => $owner->id, 'role' => GroupMember::OWNER, 'state' => 'active']);
            $group->forceFill(['members_count' => 1])->save();
            $this->log->record($owner, 'group.create', 'group', $group->id, ['name' => $group->name]);

            return $group;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(User $actor, Group $group, array $data): void
    {
        if (! $this->groups->canManage($actor, $group)) {
            throw new AuthorizationException;
        }
        $group->fill(array_intersect_key($data, array_flip(['name', 'tagline', 'about', 'rules', 'category', 'color', 'join_question'])));
        if (isset($data['visibility'])) {
            $group->visibility = $data['visibility'] === Group::PRIVATE ? Group::PRIVATE : Group::PUBLIC;
        }
        $group->save();
        $this->log->record($actor, 'group.update', 'group', $group->id);
    }

    /**
     * Public: in at once. Private: a request the moderators approve (with the answer to the group's question). Whoever is
     * invited is in without either. $code: a discount, where joining costs something. $link: they came with the group's link;
     * when that has just ended, or its last place went this moment, it's InviteEnded.
     */
    public function join(User $user, Group $group, ?string $answer = null, string $code = '', ?GroupInvite $link = null): string
    {
        if (! $user->hasVerifiedEmail() || $user->isSuspended() || $user->awaiting_approval_at !== null) {
            throw new AuthorizationException;
        }
        if (! $this->access->can($user, 'forum.view', $group)) {
            throw new AuthorizationException;
        }
        $m = $this->groups->membership($user, $group);
        if ($m?->state === GroupMember::BLOCKED) {
            throw new AuthorizationException;
        }
        if ($m?->state === 'active') {
            return 'active';
        }
        $invites = app(Invites::class);
        if (($url = app(JoinGates::class)->start($user, $group, $code)) !== null) {
            if ($link !== null) {
                $invites->keep($user, $link); // the payment comes back by itself, and lets them in: admit()
            }
            throw new JoinRedirect($url); // e.g. a paid group: the checkout first
        }
        $asked = $link === null && $m === null ? $invites->open($user, $group) : null;
        // Whoever invited them may no longer invite: a private group gets a request to join instead of a new member.
        $late = $asked !== null && ! $invites->senderStillMay($asked, $group);
        if ($link !== null || ($asked !== null && ! $late)) {
            if ($this->letIn($user, $group, $link)) {
                return 'active';
            }
            if ($link !== null) {
                throw new InviteEnded;
            }
        }
        $state = $group->isPrivate() ? 'pending' : 'active';
        if ($group->isPrivate() && $group->join_question && trim((string) $answer) === '' && ! $late) { // the invitation's page has no place for an answer
            throw ValidationException::withMessages(['answer' => __('forumwright::groups.answer_needed')]);
        }
        $added = $this->locked($group, function () use ($user, $group, $answer, $state): int {
            $added = $this->db->table('group_members')->insertOrIgnore([
                'group_id' => $group->id, 'user_id' => $user->id, 'role' => GroupMember::MEMBER, 'state' => $state,
                'answer' => $answer !== null ? mb_substr(trim($answer), 0, 500) : null, 'created_at' => now(),
            ]);
            if ($added === 0 && $state === 'active') { // they had asked, and the group has opened up since
                $added = $this->db->table('group_members')->where('group_id', $group->id)->where('user_id', $user->id)->where('state', 'pending')->update(['state' => 'active']);
            }
            if ($added > 0 && $state === 'active') {
                $this->db->table('groups')->where('id', $group->id)->increment('members_count');
            }

            return $added;
        });
        $invites->settle($user, $group); // they want in: an earlier no is over
        if ($m !== null) {
            $this->news->settled($group->id);
        } elseif ($added > 0 && $state === 'pending') {
            TellOfRequest::dispatch($group->id, $user->id)->afterCommit();
        }
        $this->groups->flush();

        return $state;
    }

    /** With an invitation or the link, in the same lock as everything about who's in. False: it had just ended. */
    private function letIn(User $user, Group $group, ?GroupInvite $link): bool
    {
        [$in, $by] = $this->locked($group, function () use ($user, $group, $link): array {
            $m = $this->row($user, $group);
            if ($m?->state === GroupMember::BLOCKED) {
                return [false, null];
            }
            if ($m?->state === 'active') {
                return [true, null];
            }
            $by = app(Invites::class)->use($user, $group, $link);

            return $by === null ? [false, null] : [$this->enter($user, $group, $m, $by), $by];
        });
        if ($by !== null) {
            $this->news->settled($group->id);
            app(Invites::class)->came($user, $group, $by);
        }

        return $in;
    }

    private function enter(User $user, Group $group, ?GroupMember $m, ?GroupInvite $by): bool
    {
        ($m ?? new GroupMember(['group_id' => $group->id, 'user_id' => $user->id, 'role' => GroupMember::MEMBER]))
            ->forceFill(['state' => 'active', 'invited_by' => $by?->invited_by, 'by_link' => $by?->isLink() ?? false])->save();
        $this->db->table('groups')->where('id', $group->id)->increment('members_count');

        return true;
    }

    /** Leave, or take a request back. */
    public function leave(User $user, Group $group): void
    {
        $left = $this->locked($group, function () use ($user, $group): bool {
            $m = $this->row($user, $group);
            if ($m === null || $m->state === GroupMember::BLOCKED) {
                return false;
            }
            $this->mustKeepAnOwner($group, $m, 'group');
            $this->drop($group, $m);

            return true;
        });
        if ($left) {
            $this->news->settled($group->id);
            $this->news->stoodDown($user, $group);
            app(JoinGates::class)->left($user, $group);
        }
    }

    /**
     * Somebody who runs the group takes a member out. What they wrote stays. Owners may remove everyone but the last
     * owner, moderators only plain members, and nobody themselves (that's leaving). $keepOut: they can't come back
     * until allowAgain().
     */
    public function removeMember(User $actor, Group $group, User $member, bool $keepOut = false): void
    {
        if ($group->course_id !== null) {
            throw ValidationException::withMessages(['member' => __('forumwright::groups.course_decides')]); // it would let them in again
        }
        $this->locked($group, function () use ($actor, $group, $member, $keepOut): void {
            $m = $this->row($member, $group);
            if (! $this->mayRemove($actor, $group, $m)) {
                throw new AuthorizationException;
            }
            if ($m === null || $m->state !== 'active') {
                throw ValidationException::withMessages(['member' => __('forumwright::groups.not_a_member')]);
            }
            $this->mustKeepAnOwner($group, $m);
            $this->drop($group, $m, $keepOut);
            $this->log->record($actor, 'group.remove', 'group', $group->id, ['member' => $member->id, 'kept_out' => $keepOut]);
        });
        $this->news->stoodDown($member, $group);
        // Only now, when they're out: a payment that comes in at this moment lets nobody back in. Someone who paid is told by whoever took the money.
        $told = app(JoinGates::class)->left($member, $group, removed: true);
        $this->news->decided($member, $group, 'out', say: ! $told);
    }

    /** May this member take that one out? Also for whether the menu offers it. */
    public function mayRemove(User $actor, Group $group, ?GroupMember $m): bool
    {
        if ($m !== null && $m->user_id === $actor->id) {
            return false;
        }

        return $this->groups->canManage($actor, $group) || ($this->groups->canModerate($actor, $group) && ($m === null || $m->role === GroupMember::MEMBER));
    }

    /** Someone who was kept out may join or ask again. They aren't put back in. */
    public function allowAgain(User $actor, Group $group, User $member): void
    {
        $this->mustModerate($actor, $group);
        if (GroupMember::query()->where('group_id', $group->id)->where('user_id', $member->id)->where('state', GroupMember::BLOCKED)->delete() > 0) {
            $this->log->record($actor, 'group.allow_again', 'group', $group->id, ['member' => $member->id]);
        }
        $this->groups->flush();
    }

    /**
     * In without a request or approval: after something outside admitted them (a paid group's payment). Says whether
     * they're in: somebody who's kept out stays out, however they come.
     */
    public function admit(User $user, Group $group): bool
    {
        $by = null;
        $in = $this->locked($group, function () use ($user, $group, &$by): bool {
            $by = null;
            $m = $this->row($user, $group);
            if ($m?->state === 'active') {
                return true;
            }
            if ($m?->state === GroupMember::BLOCKED) {
                return false;
            }
            $by = app(Invites::class)->use($user, $group, paid: true);

            return $this->enter($user, $group, $m, $by);
        });
        $this->news->settled($group->id);
        if ($by !== null) {
            app(Invites::class)->came($user, $group, $by);
        }

        return $in;
    }

    /** Out, because something outside ended it (a paid membership that lapsed). Owners and moderators stay. */
    public function expel(User $user, Group $group): void
    {
        $this->locked($group, function () use ($user, $group): void {
            $m = $this->row($user, $group);
            if ($m !== null && $m->role === GroupMember::MEMBER && $m->state !== GroupMember::BLOCKED) {
                $this->drop($group, $m);
            }
        });
    }

    public function approve(User $moderator, Group $group, User $member): void
    {
        $this->mustModerate($moderator, $group);
        $changed = GroupMember::query()->where('group_id', $group->id)->where('user_id', $member->id)->where('state', 'pending')->update(['state' => 'active']);
        if ($changed > 0) {
            $this->db->table('groups')->where('id', $group->id)->increment('members_count');
            $this->log->record($moderator, 'group.approve', 'group', $group->id, ['member' => $member->id]);
            app(Invites::class)->settle($member, $group);
            $this->news->decided($member, $group, 'in');
            $this->news->settled($group->id);
        }
        $this->groups->flush();
    }

    public function decline(User $moderator, Group $group, User $member): void
    {
        $this->mustModerate($moderator, $group);
        if (GroupMember::query()->where('group_id', $group->id)->where('user_id', $member->id)->where('state', 'pending')->delete() > 0) {
            $this->log->record($moderator, 'group.decline', 'group', $group->id, ['member' => $member->id]);
            $this->news->decided($member, $group, 'no');
            $this->news->settled($group->id);
        }
        $this->groups->flush();
    }

    /** Owners choose moderators and other owners. $handOver: whoever makes someone an owner becomes a member with it. */
    public function setRole(User $owner, Group $group, User $member, string $role, bool $handOver = false): void
    {
        [$changed, $handedOver] = $this->locked($group, function () use ($owner, $group, $member, $role, $handOver): array {
            if (! $this->groups->canManage($owner, $group) || ! in_array($role, [GroupMember::OWNER, GroupMember::MODERATOR, GroupMember::MEMBER], true)) {
                throw new AuthorizationException;
            }
            $m = $this->row($member, $group);
            if ($m === null || $m->state !== 'active') {
                throw ValidationException::withMessages(['member' => __('forumwright::groups.not_a_member')]);
            }
            if ($role !== GroupMember::OWNER) {
                $this->mustKeepAnOwner($group, $m);
            }
            $was = $m->role;
            if ($was !== $role) {
                $m->forceFill(['role' => $role])->save();
                $this->log->record($owner, 'group.role', 'group', $group->id, ['member' => $member->id, 'role' => $role]);
            }
            $mine = $handOver && $role === GroupMember::OWNER && ! $owner->is($member) ? $this->row($owner, $group) : null;
            $over = $mine?->state === 'active' && $mine->role === GroupMember::OWNER;
            if ($over) {
                $mine->forceFill(['role' => GroupMember::MEMBER])->save();
                $this->log->record($owner, 'group.role', 'group', $group->id, ['member' => $owner->id, 'role' => GroupMember::MEMBER]);
            }

            return [$was !== $role, $over];
        });
        if ($handedOver) {
            $this->news->stoodDown($owner, $group);
        }
        if ($changed && $role === GroupMember::MEMBER) {
            $this->news->stoodDown($member, $group);
        } elseif ($changed && ! $member->is($owner)) {
            $this->news->role($member, $group, $owner, $role === GroupMember::OWNER ? 'now_owner' : 'now_moderator');
        }
    }

    /**
     * Changes to who's in and who runs it go one after the other: two owners who step down at the same moment must not
     * leave a group without one.
     *
     * @template T
     *
     * @param  \Closure(): T  $do
     * @return T
     */
    private function locked(Group $group, \Closure $do): mixed
    {
        try {
            return $this->db->transaction(function () use ($group, $do): mixed {
                if ($this->db->table('groups')->where('id', $group->id)->whereNull('deleting_at')->lockForUpdate()->value('id') === null) {
                    throw new AuthorizationException(__('forumwright::groups.gone')); // deleted while this waited
                }
                $this->groups->flush();

                return $do();
            }, 3);
        } finally {
            $this->groups->flush();
        }
    }

    private function row(User $user, Group $group): ?GroupMember
    {
        return GroupMember::query()->where('group_id', $group->id)->where('user_id', $user->id)->lockForUpdate()->first();
    }

    private function mustKeepAnOwner(Group $group, GroupMember $m, string $field = 'member'): void
    {
        if ($m->role !== GroupMember::OWNER || $m->state !== 'active') {
            return;
        }
        // Locked, so it's how things are now and not when the request began.
        $another = GroupMember::query()->where('group_id', $group->id)->where('role', GroupMember::OWNER)->where('state', 'active')->whereKeyNot($m->id)->lockForUpdate()->first();
        if ($another === null) {
            throw ValidationException::withMessages([$field => __('forumwright::groups.last_owner')]);
        }
    }

    private function drop(Group $group, GroupMember $m, bool $keepOut = false): void
    {
        $wasActive = $m->state === 'active';
        if ($keepOut) {
            $m->forceFill(['state' => GroupMember::BLOCKED, 'role' => GroupMember::MEMBER, 'answer' => null, 'created_at' => now()])->save();
        } else {
            $m->delete();
        }
        if ($wasActive) {
            app(Invites::class)->senderLeft($m->user_id, $group->id);
            $col = $this->db->getQueryGrammar()->wrap('members_count');
            $this->db->table('groups')->where('id', $group->id)->update(['members_count' => $this->db->raw("CASE WHEN {$col} > 0 THEN {$col} - 1 ELSE 0 END")]);
        }
    }

    private function mustModerate(User $user, Group $group): void
    {
        if (! $this->groups->canModerate($user, $group)) {
            throw new AuthorizationException;
        }
    }
}
