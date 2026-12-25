<?php

namespace Forumwright\Livewire;

use Forumwright\Members\Zones;
use Forumwright\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/** A member's time zone, on Settings → Notifications: what their device says, or one they choose. Saves as they change it. */
final class TimeZone extends Component
{
    public bool $saved = false;

    /** @param string $zone what this browser says */
    public function device(string $zone): void
    {
        $user = $this->user();
        // A browser that hides where it is leaves the zone they had.
        $this->keep($user, Zones::fromBrowser($zone) ?? Zones::known($user->time_zone), false);
    }

    public function choose(string $zone): void
    {
        abort_if(Zones::known($zone) === null, 422);
        $this->keep($this->user(), $zone, true);
    }

    private function keep(User $user, ?string $zone, bool $fixed): void
    {
        $user->forceFill(['time_zone' => $zone, 'time_zone_fixed' => $fixed])->save();
        $this->saved = true;
        $this->dispatch('fw-zone'); // the question, if it's open, is answered (zone.js)
    }

    private function user(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    public function render(Zones $zones): View
    {
        $user = $this->user();
        $now = $zones->local(now(), $user);

        return view('forumwright::livewire.time-zone', [
            'now' => $now, 'city' => Zones::city($zones->of($user)), 'zone' => $zones->of($user), 'fixed' => $user->time_zone_fixed,
        ]);
    }
}
