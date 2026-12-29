<?php

namespace Forumwright\Extend;

use Forumwright\Extensions\Extension;
use Forumwright\Notifications\Kinds;
use Forumwright\Notifications\Lines;
use Illuminate\Contracts\Foundation\Application;

/**
 * Notifications of an extension's own, in the bell, by email and as a push, each with a row in every member's settings:
 *
 * (new Notification)->kind('earned', label: 'badges::messages.notify', help: 'badges::messages.notify_help',
 *     icon: 'medal', color: '#a85b00', email: true, push: true, lines: BadgeNews::class)
 *
 * Tell a member with app(Notifications\Tell::class)->member($id, 'yourname-badges.earned', about: '12').
 */
final class Notification extends BaseExtender
{
    /** @var list<array{word: string, label: string, help: string, icon: string, color: string, email: bool, push: bool, soon: bool, lines: class-string<Lines>}> */
    private array $kinds = [];

    /**
     * @param  string  $word  small letters, digits, dashes and underscores. With your extension's id before it, at most 60 characters
     * @param  string  $label  the row in the settings, a key of your own: it's said in the reader's language
     * @param  class-string<Lines>  $lines  makes the words, when somebody looks
     * @param  string  $icon  one of the toolkit's, or your own (recipes:pot)
     * @param  string  $color  behind the icon, which is white: #a85b00
     * @param  bool  $email  whether it's emailed to members who never chose
     * @param  bool  $push  the same for a push (Forumwright Pro)
     * @param  bool  $soon  emailed right away, also to who chose a daily or weekly email. For what can't wait: a reminder, a canceled event
     */
    public function kind(string $word, string $label, string $lines, string $help = '', string $icon = 'bell', string $color = '#2b59c3', bool $email = true, bool $push = true, bool $soon = false): self
    {
        $this->kinds[] = ['word' => $word, 'label' => $label, 'help' => $help, 'icon' => $icon, 'color' => $color, 'email' => $email, 'push' => $push, 'soon' => $soon, 'lines' => $lines];

        return $this;
    }

    public function register(Application $app, Extension $extension): void
    {
        foreach ($this->kinds as $kind) {
            $app->make(Kinds::class)->add($extension->id, $kind);
        }
    }
}
