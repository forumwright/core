<?php

namespace Forumwright\Livewire;

use Forumwright\Members\Connections;
use Forumwright\Models\ConnectionLabel;
use Forumwright\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * "Add friend ▾" on a profile, and everything after it: Requested (take it back), their request (accept, as
 * another label, or decline), connected (remove). Holds ids and a state word only.
 */
final class ConnectButton extends Component
{
    #[Locked]
    public int $userId;

    #[Locked]
    public string $state = 'none'; // none | out | in | connected

    #[Locked]
    public ?int $labelId = null;

    #[Locked]
    public ?int $subjectId = null;

    public string $error = '';

    public function mount(User $user): void
    {
        $this->userId = $user->id;
        $this->read();
    }

    public function ask(int $labelId, Connections $connections): void
    {
        [$me, $them] = $this->people();
        if ($me === null || $them === null) {
            return;
        }
        $label = $connections->askable()->get($labelId);
        if (! $label instanceof ConnectionLabel) {
            return;
        }
        if (RateLimiter::tooManyAttempts('connect:'.$me->id, 30)) {
            $this->error = __('forumwright::connections.slow_down');

            return;
        }
        RateLimiter::hit('connect:'.$me->id, 3600);
        try {
            $connections->request($me, $them, $label);
            $this->error = '';
        } catch (\DomainException $e) {
            $this->error = $e->getMessage();
        }
        $this->read();
    }

    public function accept(?int $labelId, Connections $connections): void
    {
        [$me, $them] = $this->people();
        if ($me !== null && $them !== null) {
            $connections->accept($me, $them, $labelId === null ? null : $connections->askable()->get($labelId));
        }
        $this->read();
    }

    /** Decline theirs, or take back yours. */
    public function withdraw(Connections $connections): void
    {
        [$me, $them] = $this->people();
        if ($me !== null && $them !== null) {
            $connections->withdraw($me, $them);
        }
        $this->read();
    }

    public function remove(Connections $connections): void
    {
        [$me, $them] = $this->people();
        if ($me !== null && $them !== null) {
            $connections->remove($me, $them);
        }
        $this->read();
    }

    public function render(Connections $connections): View
    {
        $them = User::query()->find($this->userId, ['id', 'display_name']);

        return view('forumwright::livewire.connect-button', [
            'labels' => $connections->askable(), 'label' => $this->labelId === null ? null : $connections->labels()->get($this->labelId),
            'name' => (string) $them?->display_name, 'adminSet' => $this->labelId !== null && $connections->labels()->get($this->labelId)?->kind === 'admin',
        ]);
    }

    /** @return array{0: ?User, 1: ?User} */
    private function people(): array
    {
        $me = auth()->user();
        if (! $me instanceof User) {
            $this->redirectRoute('login', navigate: false);

            return [null, null];
        }

        return [$me, User::query()->active()->find($this->userId)];
    }

    private function read(): void
    {
        $me = auth()->user();
        $them = User::query()->find($this->userId);
        $link = $me instanceof User && $them !== null ? app(Connections::class)->between($me, $them) : null;
        $this->labelId = $link?->label_id;
        $this->subjectId = $link?->subject_id;
        $this->state = match (true) {
            $link === null => 'none',
            $link->isAccepted() => 'connected',
            $link->requested_by === $me->id => 'out',
            default => 'in',
        };
    }
}
