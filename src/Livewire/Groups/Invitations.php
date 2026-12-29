<?php

namespace Forumwright\Livewire\Groups;

use Forumwright\Groups\GroupAccess;
use Forumwright\Groups\Invites;
use Forumwright\Models\Group;
use Forumwright\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/** Under Manage: who's invited and hasn't come yet, the group's link, and whether every member may invite. */
final class Invitations extends Component
{
    #[Locked]
    public int $groupId;

    public function mount(Group $group): void
    {
        $this->groupId = $group->id;
    }

    #[On('group-invites-changed')]
    public function again(): void {}

    public function takeBack(int $id, Invites $invites): void
    {
        $this->guard(fn () => $invites->takeBack($this->me(), $this->group(), $id));
    }

    public function linkOff(Invites $invites): void
    {
        $this->guard(fn () => $invites->linkOff($this->me(), $this->group()));
    }

    public function everyMember(bool $may, Invites $invites): void
    {
        $this->guard(fn () => $invites->membersMayInvite($this->me(), $this->group(), $may));
    }

    public function render(GroupAccess $access, Invites $invites): View
    {
        $group = $this->group();
        abort_unless($invites->mayLink($this->me(), $group), 403);
        $link = $invites->link($group);
        $open = $invites->byName($group);

        return view('forumwright::livewire.groups.invitations', [
            'group' => $group, 'count' => (clone $open)->count(), 'open' => $open->with(['user:id,handle,display_name,avatar_path', 'by:id,display_name'])->orderBy('created_at')->orderBy('id')->limit(100)->get(),
            'link' => $link, 'on' => $invites->linkIsOn($link), 'url' => $link === null ? null : $invites->url($link), 'canManage' => $access->canManage($this->me(), $group),
        ]);
    }

    private function guard(\Closure $do): void
    {
        $this->resetErrorBag();
        try {
            $do();
        } catch (AuthorizationException) {
            $this->addError('invites', __('forumwright::groups.not_allowed'));
        }
    }

    private function group(): Group
    {
        return Group::query()->findOrFail($this->groupId);
    }

    private function me(): User
    {
        $me = auth()->user();
        abort_unless($me instanceof User, 403);

        return $me;
    }
}
