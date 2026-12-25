<?php

namespace Forumwright\Livewire\Groups;

use Forumwright\Groups\GroupAccess;
use Forumwright\Groups\Groups;
use Forumwright\Groups\JoinGates;
use Forumwright\Groups\JoinRedirect;
use Forumwright\Models\Group;
use Forumwright\Models\GroupMember;
use Forumwright\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Join, ask to join (private groups, with the group's question), or leave. */
final class JoinButton extends Component
{
    #[Locked]
    public int $groupId;

    /** From the page's address (?code=), for whoever sells the way in. */
    #[Locked]
    public string $code = '';

    public string $state = 'none'; // none | pending | active | blocked

    public bool $asking = false;

    public string $answer = '';

    public bool $wide = false;

    public function mount(Group $group, GroupAccess $access, bool $wide = false): void
    {
        $this->groupId = $group->id;
        $this->wide = $wide;
        $this->code = is_string($code = request()->query('code')) ? mb_substr($code, 0, 40) : '';
        $this->state = $access->membership(auth()->user() instanceof User ? auth()->user() : null, $group)->state ?? 'none';
    }

    public function join(Groups $groups): mixed
    {
        $me = auth()->user();
        $group = Group::query()->findOrFail($this->groupId);
        if (! $me instanceof User) {
            $this->code === '' ?: redirect()->setIntendedUrl($group->url().'?code='.rawurlencode($this->code)); // back here with it after signing in

            return $this->redirectRoute('login', navigate: false);
        }
        if ($group->isPrivate() && $group->join_question && ! $this->asking) {
            $this->asking = true;

            return null;
        }
        try {
            $this->state = $groups->join($me, $group, $this->answer, $this->code);
            $this->asking = false;
        } catch (ValidationException $e) {
            $this->addError('answer', (string) collect($e->errors())->flatten()->first());
        } catch (AuthorizationException) {
            $this->addError('answer', __('forumwright::groups.cannot_join'));
        } catch (JoinRedirect $go) {
            return $this->redirect($go->url, navigate: false);
        }

        // A new member sees the post box and the posts of a private group: reload the page.
        return $this->state === 'active' ? $this->redirect($group->url(), navigate: false) : null;
    }

    public function leave(Groups $groups): mixed
    {
        $me = auth()->user();
        abort_unless($me instanceof User, 403);
        $group = Group::query()->findOrFail($this->groupId);
        try {
            $groups->leave($me, $group);
        } catch (ValidationException) {
            $this->dispatch('group-only-owner'); // the group's page says what to do instead

            return null;
        }

        return $this->redirect($group->url(), navigate: false);
    }

    public function render(GroupAccess $access): View
    {
        $group = Group::query()->findOrFail($this->groupId);
        $gates = app(JoinGates::class);
        $me = auth()->user();
        $onlyOwner = $this->state === 'active' && $me instanceof User && $access->membership($me, $group)?->role === GroupMember::OWNER
            && ! GroupMember::query()->where('group_id', $group->id)->where('role', GroupMember::OWNER)->where('state', 'active')->where('user_id', '!=', $me->id)->exists();
        $warning = $this->state === 'active' && $me instanceof User ? $gates->warn($group, $me) : null;

        return view('forumwright::livewire.groups.join-button', ['question' => $group->join_question, 'gateLabel' => $gates->label($group, $this->code), 'leaveWarning' => $warning, 'onlyOwner' => $onlyOwner]);
    }
}
