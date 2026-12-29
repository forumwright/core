<?php

namespace Forumwright\Livewire\Groups;

use Forumwright\Groups\GroupAccess;
use Forumwright\Groups\Groups;
use Forumwright\Groups\Invites;
use Forumwright\Groups\JoinGates;
use Forumwright\Models\Group;
use Forumwright\Models\GroupMember;
use Forumwright\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * What the ••• beside a member does (partials/person-menu): their role, making them an owner, taking them out. The
 * list itself stays plain Blade; only this and its dialog are Livewire.
 */
final class GroupPeople extends Component
{
    #[Locked]
    public int $groupId;

    /** The page to come back to, with the list as it was. */
    #[Locked]
    public string $back = '';

    #[Locked]
    public ?int $person = null;

    /** remove | owner: the dialog that's open */
    #[Locked]
    public string $asking = '';

    public bool $keepOut = false;

    public bool $handOver = false;

    public function mount(Group $group): void
    {
        abort_if($group->course_id !== null, 404); // a course decides itself who's in
        $this->groupId = $group->id;
        $this->back = request()->fullUrl();
    }

    /** @param string $do moderator, member (done at once), owner or remove (asked first) */
    #[On('group-person')]
    public function choose(int $id, string $do, Groups $groups): mixed
    {
        abort_unless(in_array($do, ['moderator', 'member', 'owner', 'remove'], true), 404);
        $this->resetErrorBag();
        $this->reset('keepOut', 'handOver');
        $this->person = $id;
        $this->asking = $do;
        if (in_array($do, ['owner', 'remove'], true)) {
            return null; // the dialog
        }

        return $this->act(fn (User $me, Group $group, User $member) => $groups->setRole($me, $group, $member, $do),
            $do === 'moderator' ? 'is_moderator_now' : 'is_member_now');
    }

    public function confirmed(Groups $groups): mixed
    {
        return match ($this->asking) {
            'owner' => $this->act(fn (User $me, Group $group, User $member) => $groups->setRole($me, $group, $member, GroupMember::OWNER, $this->handOver),
                $this->handOver ? 'handed_over' : 'is_owner_now'),
            'remove' => $this->act(fn (User $me, Group $group, User $member) => $groups->removeMember($me, $group, $member, $this->keepOut),
                $this->keepOut ? 'is_kept_out' : 'is_removed'),
            default => null,
        };
    }

    public function shut(): void
    {
        $this->reset('person', 'asking', 'keepOut', 'handOver');
        $this->resetErrorBag();
    }

    public function render(GroupAccess $access): View
    {
        $group = Group::query()->findOrFail($this->groupId);
        $me = $this->me();
        abort_unless($access->canModerate($me, $group), 403);
        $m = $this->person === null ? null : GroupMember::query()->where('group_id', $group->id)->where('user_id', $this->person)
            ->where('state', 'active')->with('user:id,handle,display_name,avatar_path')->first();

        return view('forumwright::livewire.groups.group-people', [
            'group' => $group, 'm' => $m?->user === null ? null : $m,
            'linkOn' => $m?->user !== null && $this->asking === 'remove' && app(Invites::class)->linkIsOn(app(Invites::class)->link($group)),
            'iOwn' => $access->membership($me, $group)?->role === GroupMember::OWNER,
            'pays' => $m?->user !== null && $this->asking === 'remove' ? app(JoinGates::class)->payer($m->user, $group, $access->canManage($me, $group)) : null,
        ]);
    }

    /** @param \Closure(User, Group, User): void $do */
    private function act(\Closure $do, string $said): mixed
    {
        $group = Group::query()->findOrFail($this->groupId);
        $member = User::query()->find($this->person);
        try {
            if ($member === null) {
                throw ValidationException::withMessages(['member' => __('forumwright::groups.not_a_member')]);
            }
            $do($this->me(), $group, $member);
        } catch (AuthorizationException) {
            $this->addError('person', __('forumwright::groups.not_allowed'));

            return null;
        } catch (ValidationException $e) {
            $this->addError('person', (string) collect($e->errors())->flatten()->first());

            return null;
        }
        session()->flash('status', __('forumwright::groups.'.$said, ['name' => $member->firstName(), 'group' => $group->name]));

        return $this->redirect($this->handOver ? $group->url().'?tab=members' : $this->back, navigate: false);
    }

    private function me(): User
    {
        $me = auth()->user();
        abort_unless($me instanceof User, 403);

        return $me;
    }
}
