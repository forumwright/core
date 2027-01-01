<?php

namespace Forumwright\Livewire\Groups;

use Forumwright\Access\NotYet;
use Forumwright\Groups\Groups;
use Forumwright\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('forumwright::layouts.app')]
#[Title('Start a group')]
final class CreateGroup extends Component
{
    public string $name = '';

    public string $tagline = '';

    public string $about = '';

    public string $rules = '';

    public string $category = '';

    public string $color = '#1e3a8a';

    public string $visibility = 'public';

    public string $join_question = '';

    public function mount(): void
    {
        abort_unless($this->me()->can('group.create'), 403, app(NotYet::class)->say($this->me(), 'group.create'));
    }

    public function create(Groups $groups): mixed
    {
        $data = $this->validate([
            'name' => ['required', 'string', 'min:3', 'max:80'],
            'tagline' => ['nullable', 'string', 'max:160'],
            'about' => ['nullable', 'string', 'max:5000'],
            'rules' => ['nullable', 'string', 'max:3000'],
            'category' => ['nullable', 'string', 'max:40'],
            'color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'visibility' => ['required', 'in:public,private'],
            'join_question' => ['nullable', 'string', 'max:200'],
        ]);
        foreach ($data as $k => $v) {
            $data[$k] = is_string($v) && trim($v) === '' ? null : $v;
        }
        try {
            $group = $groups->create($this->me(), $data + ['name' => $this->name]);
        } catch (AuthorizationException $e) {
            $this->addError('name', $e->getMessage());

            return null;
        }

        return $this->redirect($group->url(), navigate: false);
    }

    public function render(): View
    {
        return view('forumwright::livewire.groups.create-group');
    }

    private function me(): User
    {
        $me = auth()->user();
        abort_unless($me instanceof User, 403);

        return $me;
    }
}
