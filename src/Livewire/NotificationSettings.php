<?php

namespace Forumwright\Livewire;

use Forumwright\Models\User;
use Forumwright\Notifications\Preferences;
use Forumwright\Support\Pro;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** What a member hears about and where: each type on the site and by email, and when emails go out. Saves as you change it. */
#[Layout('forumwright::layouts.app')]
#[Title('Notifications')]
final class NotificationSettings extends Component
{
    /** @var array<string, array{site: bool, email: bool, push: bool}> */
    public array $prefs = [];

    public string $timing = 'daily';

    public bool $saved = false;

    public function mount(): void
    {
        $user = $this->user();
        $this->prefs = Preferences::for($user);
        $this->timing = in_array($user->notify_digest, Preferences::TIMING, true) ? $user->notify_digest : 'daily';
    }

    public function updated(): void
    {
        $clean = [];
        foreach (Preferences::TYPES as $type) {
            $clean[$type] = ['site' => (bool) ($this->prefs[$type]['site'] ?? true), 'email' => (bool) ($this->prefs[$type]['email'] ?? true), 'push' => (bool) ($this->prefs[$type]['push'] ?? true)];
        }
        $timing = in_array($this->timing, Preferences::TIMING, true) ? $this->timing : 'daily';
        $this->user()->forceFill(['notify_prefs' => $clean, 'notify_digest' => $timing])->save();
        $this->prefs = $clean;
        $this->timing = $timing;
        $this->saved = true;
    }

    private function user(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    public function render(): View
    {
        return view('forumwright::livewire.notification-settings', ['types' => Preferences::TYPES, 'timings' => Preferences::TIMING, 'push' => app(Pro::class)->has('push'), 'accepted' => DB::table('mail_senders')->where('user_id', auth()->id())->exists()]);
    }
}
