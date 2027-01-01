<?php

namespace Forumwright\Livewire\Groups;

use Forumwright\Groups\Invites;
use Forumwright\Members\Zones;
use Forumwright\Models\Group;
use Forumwright\Models\GroupInvite;
use Forumwright\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/** Inviting into a group: by name, and (for those who run it) by link. The button is on the group's page, the dialog is this. */
final class InvitePeople extends Component
{
    public const DAYS = [1, 7, 30];

    public const MOST = [10, 25, 100];

    #[Locked]
    public int $groupId;

    #[Locked]
    public bool $open = false;

    #[Locked]
    public string $tab = 'name';

    public string $term = '';

    /** @var list<int> */
    #[Locked]
    public array $picked = [];

    public string $note = '';

    #[Locked]
    public string $done = '';

    /** For a link that isn't there yet, and what's chosen for the one that is. */
    #[Locked]
    public int $days = 30;

    public string $date = '';

    #[Locked]
    public ?int $most = 25;

    public function mount(Group $group): void
    {
        $this->groupId = $group->id;
    }

    #[On('group-invite')]
    public function show(string $tab = 'name'): void
    {
        $this->reset('term', 'picked', 'note', 'done');
        $this->resetErrorBag();
        $this->open = true;
        $this->turn($tab);
    }

    public function shut(): void
    {
        $this->open = false;
        $this->reset('term', 'picked', 'note', 'done');
    }

    public function turn(string $tab): void
    {
        $this->tab = $tab === 'link' && $this->invites()->mayLink($this->me(), $this->group()) ? 'link' : 'name';
        $this->resetErrorBag();
        $link = $this->tab === 'link' ? $this->invites()->link($this->group()) : null;
        if ($link !== null) {
            $this->most = $link->max_uses;
            $this->days = 0;
            $this->date = (string) Zones::reader($link->ends_at)?->toDateString();
        }
    }

    public function add(int $id): void
    {
        $this->done = '';
        if (count($this->picked) < Invites::PICKED && ! in_array($id, $this->picked, true) && $this->invites()->finds($this->me(), $id) && in_array($this->stateOf($id), ['add', 'asked'], true)) {
            $this->picked[] = $id;
        }
        $this->term = '';
    }

    public function off(int $id): void
    {
        $this->picked = array_values(array_filter($this->picked, fn (int $x) => $x !== $id));
    }

    public function invite(): void
    {
        $this->resetErrorBag();
        $this->validate(['note' => ['nullable', 'string', 'max:'.Invites::WORDS]]);
        if ($this->picked === []) {
            $this->addError('who', __('forumwright::groups.invite_nobody'));

            return;
        }
        try {
            $did = $this->invites()->invite($this->me(), $this->group(), $this->picked, $this->note);
            $this->done = implode(' ', array_filter([
                $did['invited'] > 0 ? trans_choice('forumwright::groups.invite_done', $did['invited'], ['count' => $did['invited']]) : null,
                $did['in'] > 0 ? trans_choice('forumwright::groups.invite_done_in', $did['in'], ['count' => $did['in']]) : null,
                $did['missed'] > 0 ? trans_choice('forumwright::groups.invite_done_not', $did['missed'], ['count' => $did['missed']]) : null,
            ]));
            $this->reset('picked', 'note', 'term');
        } catch (AuthorizationException) {
            $this->addError('who', __('forumwright::groups.not_allowed'));
        } catch (ValidationException $e) {
            $this->addError('who', (string) collect($e->errors())->flatten()->first());
        }
        $this->dispatch('group-invites-changed');
    }

    public function ends(int $days): void
    {
        abort_unless(in_array($days, self::DAYS, true), 404);
        $this->days = $days;
        $this->date = '';
        $this->saved(ends: now()->addDays($days));
    }

    public function updatedDate(): void
    {
        $this->resetErrorBag('date');
        $day = rescue(fn () => Carbon::createFromFormat('!Y-m-d', $this->date), null, false);
        if (! $day instanceof Carbon || $day->format('Y-m-d') !== $this->date || Invites::until($this->date, $this->me())->isPast() || $day->greaterThan(now()->addYear())) {
            $this->addError('date', __('forumwright::groups.link_date_wrong'));

            return;
        }
        $this->days = 0;
        $this->saved(ends: Invites::until($this->date, $this->me()));
    }

    public function for(int $most): void
    {
        abort_unless(in_array($most, [0, ...self::MOST], true), 404);
        $this->most = $most === 0 ? null : $most;
        $this->saved(most: $this->most);
    }

    public function newLink(): void
    {
        if ($this->getErrorBag()->has('date')) {
            return;
        }
        $ends = $this->days > 0 ? now()->addDays($this->days) : ($this->date !== '' && Invites::until($this->date, $this->me())->isFuture() ? Invites::until($this->date, $this->me()) : now()->addDays(30));
        $this->invites()->newLink($this->me(), $this->group(), $ends, $this->most);
        $this->dispatch('group-invites-changed');
    }

    public function linkOff(): void
    {
        $this->invites()->linkOff($this->me(), $this->group());
        $this->days = 30;
        $this->date = '';
        $this->most = 25;
        $this->dispatch('group-invites-changed');
    }

    public function render(): View
    {
        $group = $this->group();
        $me = $this->me();
        abort_unless($this->invites()->mayInvite($me, $group), 403);
        $found = $this->open && $this->tab === 'name' ? $this->invites()->find($me, $this->term)->reject(fn (User $u) => in_array($u->id, $this->picked, true)) : collect();
        $link = $this->open && $this->tab === 'link' ? $this->invites()->link($group) : null;

        return view('forumwright::livewire.groups.invite-people', [
            'group' => $group, 'mayLink' => $this->open && $this->invites()->mayLink($me, $group), 'found' => $found, 'states' => $this->invites()->states($me, $group, $found),
            'people' => $this->picked === [] ? collect() : User::query()->whereKey($this->picked)->get(['id', 'handle', 'display_name', 'avatar_path'])->sortBy(fn (User $u) => array_search($u->id, $this->picked, true)),
            'until' => now()->addDays(Invites::DAYS), 'link' => $link, 'on' => $this->invites()->linkIsOn($link), 'url' => $link === null ? null : $this->invites()->url($link),
        ]);
    }

    /** Chosen for a link that's there already: it takes effect at once, and the address stays. */
    private function saved(?Carbon $ends = null, int|false|null $most = false): void
    {
        if ($this->invites()->link($this->group()) instanceof GroupInvite) {
            $this->invites()->changeLink($this->me(), $this->group(), $ends, $most);
            $this->dispatch('group-invites-changed');
        }
    }

    private function stateOf(int $id): string
    {
        $one = User::query()->whereKey($id)->get(['id']);

        return $this->invites()->states($this->me(), $this->group(), $one)[$id]['state'] ?? 'cant';
    }

    private function invites(): Invites
    {
        return app(Invites::class);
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
