<?php

namespace Forumwright\Livewire;

use Forumwright\Members\Blocks;
use Forumwright\Models\Report;
use Forumwright\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** The More menu on someone else's profile: block or unblock, report. */
final class ProfileActions extends Component
{
    #[Locked]
    public int $userId;

    public bool $blocked = false;

    public bool $reporting = false;

    public string $reason = 'spam';

    public bool $reported = false;

    public function mount(User $user, bool $blocked): void
    {
        $this->userId = $user->id;
        $this->blocked = $blocked;
    }

    public function toggleBlock(Blocks $blocks): mixed
    {
        $me = $this->me();
        $target = User::query()->findOrFail($this->userId);
        $this->blocked ? $blocks->unblock($me, $target) : $blocks->block($me, $target);
        $this->blocked ?: $this->dispatch('fw-blocked');
        $this->blocked = ! $this->blocked;

        // The page shows Follow/Message from the server: reload it so they appear or disappear.
        return $this->redirect(route('forumwright.profile', $target->handle), navigate: false);
    }

    public function report(): void
    {
        $me = $this->me();
        if ($me->id === $this->userId || RateLimiter::tooManyAttempts('report-profile:'.$me->id, 10)) {
            return;
        }
        if (! $me->hasVerifiedEmail()) { // as for everything else that reaches the team's queue
            $this->addError('reason', __('forumwright::members.report_confirm_first'));

            return;
        }
        RateLimiter::hit('report-profile:'.$me->id, 3600);
        Report::query()->firstOrCreate( // an open one isn't doubled; one that was closed doesn't stop a new one
            ['reporter_id' => $me->id, 'subject_type' => 'user', 'subject_id' => $this->userId, 'status' => 'open'],
            ['subject_user_id' => $this->userId, 'reason' => in_array($this->reason, Report::REASONS, true) ? $this->reason : 'other'],
        );
        $this->reporting = false;
        $this->reported = true;
    }

    public function render(): View
    {
        return view('forumwright::livewire.profile-actions');
    }

    private function me(): User
    {
        $me = auth()->user();
        abort_unless($me instanceof User, 403);

        return $me;
    }
}
