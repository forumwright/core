<?php

namespace Forumwright\Livewire\Groups;

use Forumwright\Groups\GroupRemoval;
use Forumwright\Models\Group;
use Forumwright\Models\User;
use Forumwright\Support\SameName;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** The last card on Manage: what goes with the group, its name typed, and it's gone. */
final class DeleteGroup extends Component
{
    #[Locked]
    public int $groupId = 0;

    public bool $asking = false;

    public string $name = '';

    public function mount(Group $group): void
    {
        $this->groupId = $group->id;
    }

    public function ask(): void
    {
        $this->reset('name');
        $this->resetErrorBag();
        $this->asking = true;
    }

    public function shut(): void
    {
        $this->reset('name', 'asking');
        $this->resetErrorBag();
    }

    public function deleteGroup(GroupRemoval $removal): void
    {
        $this->resetErrorBag();
        $group = $this->group($removal);
        if (! SameName::is($this->name, $group->name)) {
            $this->addError('name', __('forumwright::groups.delete_name_wrong'));

            return;
        }
        $removal->delete($this->me(), $group);
        session()->flash('status', __('forumwright::groups.deleted', ['group' => $group->name]));
        $this->redirect(route('forumwright.groups'));
    }

    public function render(GroupRemoval $removal): View
    {
        $group = $this->group($removal);

        return view('forumwright::livewire.groups.delete-group', [
            'group' => $group, 'ways' => $this->asking ? array_filter(['course' => $removal->inTheWay($this->me(), $group), 'sold' => $removal->sold($this->me(), $group)]) : [], 'n' => $this->asking ? $removal->outlook($group) : [],
        ]);
    }

    private function group(GroupRemoval $removal): Group
    {
        $group = Group::query()->findOrFail($this->groupId);
        abort_unless($removal->mayDelete($this->me(), $group), 403);

        return $group;
    }

    private function me(): User
    {
        $u = auth()->user();
        abort_unless($u instanceof User, 403);

        return $u;
    }
}
