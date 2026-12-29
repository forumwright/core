<?php

namespace Forumwright\Livewire;

use Forumwright\Models\User;
use Forumwright\Notifications\Kinds;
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
        $this->prefs = self::named(Preferences::for($user));
        $this->timing = in_array($user->notify_digest, Preferences::TIMING, true) ? $user->notify_digest : 'daily';
    }

    public function updated(): void
    {
        $user = $this->user();
        $clean = [];
        foreach (Preferences::for($user) as $type => $now) {
            $new = $this->prefs[self::name($type)] ?? [];
            $clean[$type] = ['site' => (bool) ($new['site'] ?? $now['site']), 'email' => (bool) ($new['email'] ?? $now['email']), 'push' => (bool) ($new['push'] ?? $now['push'])];
        }
        $timing = in_array($this->timing, Preferences::TIMING, true) ? $this->timing : 'daily';
        // What they chose for an extension that's off now stays, for when it's back.
        $user->forceFill(['notify_prefs' => $clean + (is_array($user->notify_prefs) ? $user->notify_prefs : []), 'notify_digest' => $timing])->save();
        $this->prefs = self::named($clean);
        $this->timing = $timing;
        $this->saved = true;
    }

    /** A dot in a name would be a step deeper for Livewire: "yourname-badges.earned" is "yourname-badges:earned" here. */
    private static function name(string $type): string
    {
        return str_replace('.', ':', $type);
    }

    /**
     * @param  array<string, array{site: bool, email: bool, push: bool}>  $prefs
     * @return array<string, array{site: bool, email: bool, push: bool}>
     */
    private static function named(array $prefs): array
    {
        return array_combine(array_map(self::name(...), array_keys($prefs)), $prefs);
    }

    private function user(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    public function render(): View
    {
        $types = [];
        foreach (Preferences::types() as $type) {
            $added = app(Kinds::class)->get($type);
            $types[self::name($type)] = ['label' => __($added['label'] ?? 'forumwright::notifications.type_'.$type), 'help' => $added === null ? __('forumwright::notifications.type_'.$type.'_help') : ($added['help'] === '' ? '' : __($added['help'])), 'soon' => $added['soon'] ?? false];
        }

        return view('forumwright::livewire.notification-settings', ['types' => $types, 'timings' => Preferences::TIMING, 'push' => app(Pro::class)->has('push'), 'accepted' => DB::table('mail_senders')->where('user_id', auth()->id())->exists()]);
    }
}
