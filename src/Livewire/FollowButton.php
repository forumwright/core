<?php

namespace Forumwright\Livewire;

use Forumwright\Members\Blocks;
use Forumwright\Members\Follows;
use Forumwright\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** The one interactive piece of a profile page. Holds ids and booleans only, so its snapshot stays tiny. */
final class FollowButton extends Component
{
    #[Locked]
    public int $userId;

    public bool $following = false;

    public int $followers = 0;

    public function mount(User $user, bool $following): void
    {
        $this->userId = $user->id;
        $this->following = $following;
        $this->followers = $user->followers_count;
    }

    public function toggle(Follows $follows): void
    {
        $viewer = auth()->user();
        if (! $viewer instanceof User) {
            $this->redirectRoute('login', navigate: false);

            return;
        }
        if (! $viewer->hasVerifiedEmail() || $viewer->id === $this->userId || ! $viewer->can('member.follow')) {
            return;
        }
        if (RateLimiter::tooManyAttempts('follow:'.$viewer->id, 60)) {
            return;
        }
        RateLimiter::hit('follow:'.$viewer->id, 3600);
        $target = User::query()->active()->findOrFail($this->userId);
        if (app(Blocks::class)->between($viewer, $target)) {
            return;
        }
        $this->following ? $follows->unfollow($viewer, $target) : $follows->follow($viewer, $target);
        $this->following = $follows->isFollowing($viewer, $target);
        $this->followers = (int) User::query()->whereKey($this->userId)->value('followers_count');
    }

    public function render(): View
    {
        return view('forumwright::livewire.follow-button');
    }
}
