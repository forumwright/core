<?php

namespace Forumwright\Door;

use Forumwright\Access\AccessResolver;
use Forumwright\Forum\TagAccess;
use Forumwright\Menu\Menus;
use Forumwright\Models\Role;
use Forumwright\Models\User;
use Forumwright\Pages\Renderer;
use Forumwright\Settings\Settings;
use Forumwright\Settings\ShareImage;

/**
 * Whether the community is closed to visitors, and who gets in. This is the one place that knows; Lock asks it on every
 * address. No query of its own: the settings and the member are read on every page anyway.
 */
final class Door
{
    public const KEY = 'site.door';

    /** What new members met before the owner closed it: set() puts it back when it opens to everybody, if nobody changed it since. */
    public const APPROVAL_BEFORE = 'site.door_approval_before';

    public const OPEN = 'open';

    /** For good: whoever is a member gets in. */
    public const MEMBERS = 'members';

    /** Until the owner opens it: only they, and the people they named (users.early_in_at). */
    public const WAITING = 'waiting';

    public const STAY = 'stay';

    public const DELETE = 'delete';

    /** Seconds to change one's mind before anything elsewhere is deleted: it can't be brought back. */
    public const GRACE = 600;

    private bool $asIfOpen = false;

    /** @var array{state: string, line: string, front: string, ask: bool}|null */
    private ?array $supposed = null;

    /** Someone who isn't let in is looking at one of the open pages: nothing from inside goes on it. */
    private bool $outside = false;

    public function __construct(private readonly Settings $settings, private readonly AccessResolver $access) {}

    /** What it would look like, for this one request: the owner looks before they decide. Nothing is saved. */
    public function suppose(string $state, string $line, bool $home, bool $ask): void
    {
        $this->supposed = ['state' => $state, 'line' => $line, 'front' => $home ? 'home' : 'door', 'ask' => $ask];
    }

    /** While the owner looks: whether they'd say yes to each new member. */
    public function supposedAsk(): ?bool
    {
        return $this->supposed['ask'] ?? null;
    }

    private function read(): mixed
    {
        return $this->supposed ?? $this->settings->get(self::KEY);
    }

    /** Anything unclear is closed. */
    public function state(): string
    {
        $door = $this->read();
        if ($door === null) {
            return $this->settings->wereRead() ? self::OPEN : self::MEMBERS;
        }
        $state = is_array($door) ? $door['state'] ?? null : null;

        return in_array($state, [self::OPEN, self::WAITING], true) ? $state : self::MEMBERS;
    }

    public function closed(): bool
    {
        return $this->state() !== self::OPEN;
    }

    public function waiting(): bool
    {
        return $this->state() === self::WAITING;
    }

    /** When it was last opened or closed. */
    public function since(): int
    {
        $door = $this->read();

        return is_array($door) ? (int) ($door['since'] ?? 0) : 0;
    }

    /** The owner's own line for the door, before the opening day. */
    public function line(): string
    {
        $door = $this->read();

        return is_array($door) && is_string($door['line'] ?? null) ? $door['line'] : '';
    }

    public function lets(?User $user): bool
    {
        $state = $this->state();
        if ($state === self::OPEN) {
            return true;
        }
        if ($user === null || $user->suspended_at !== null || $user->anonymized_at !== null || ! $user->isFromHere()) {
            return false;
        }
        $in = $user->hasVerifiedEmail() && $user->awaiting_approval_at === null && ($state === self::MEMBERS || $user->early_in_at !== null);

        // The owner always: a site nobody can open again would be the worse mistake.
        return $in || $this->access->rolesFor($user)->contains(fn (Role $r) => $r->grants_all);
    }

    /**
     * All a closed community says to somebody outside, in its door and wherever else it's named (a link's preview, an embed, an
     * email): its name, its tagline, that it's for members, and before the opening day the owner's own line. No numbers, no
     * people, no titles, and never on a picture.
     *
     * @return array{name: string, tagline: string, title: string, line: string}
     */
    public function says(): array
    {
        $tagline = trim((string) $this->settings->get('site.tagline', ''));
        $waiting = $this->waiting();

        return [
            'name' => (string) $this->settings->get('site.name', config('app.name')),
            'tagline' => $tagline,
            'title' => __($waiting ? 'forumwright::door.waiting_title' : 'forumwright::door.members_title'),
            'line' => $waiting ? ($this->line() !== '' ? $this->line() : __('forumwright::door.waiting_line')) : ($tagline !== '' ? $tagline : __('forumwright::door.members_line')),
        ];
    }

    /** Whether visitors see the home page the owner built instead of the door. */
    public function showsHome(): bool
    {
        $door = $this->read();

        return is_array($door) && ($door['front'] ?? null) === 'home';
    }

    /**
     * Who stands for "everybody who may come in", for whatever asks what all of them may read: a guest while the community
     * is open, and somebody who joined a moment ago while it's closed.
     */
    public function everyone(): ?User
    {
        return $this->closed() ? TagAccess::newcomer() : null;
    }

    /**
     * What's on other networks already: whether it has to go because the community is closed. Only when the owner asked for
     * that, and after the time to change their mind.
     */
    public function takesBack(): bool
    {
        $door = $this->read();

        return $this->state() === self::MEMBERS && is_array($door) && ($door['elsewhere'] ?? null) === self::DELETE && (int) ($door['since'] ?? 0) <= now()->subSeconds(self::GRACE)->getTimestamp();
    }

    /** Until the deleting begins: minutes left to change one's mind. Null when nothing is to be deleted, or it has begun. */
    public function minutesLeft(): ?int
    {
        $door = $this->read();
        if ($this->state() !== self::MEMBERS || ! is_array($door) || ($door['elsewhere'] ?? null) !== self::DELETE || $this->takesBack()) {
            return null;
        }

        return max(1, (int) ceil(((int) ($door['since'] ?? 0) + self::GRACE - now()->getTimestamp()) / 60));
    }

    /**
     * Decides which copies on other networks have to go. Everything there was public once, so being closed is no reason by
     * itself: unless the owner asked for it, each copy is judged as if the community were open. What a moderator takes
     * down, or its author, goes as always.
     *
     * @template T
     *
     * @param  \Closure(): T  $decide
     * @return T
     */
    public function aboutCopies(\Closure $decide): mixed
    {
        $was = $this->asIfOpen;
        $this->asIfOpen = ! $this->takesBack();
        try {
            return $decide();
        } finally {
            $this->asIfOpen = $was;
        }
    }

    /**
     * What the rules say about visitors, whatever the door says: for an answer that's kept, and counts when the community is
     * open. Never for what somebody outside is shown now.
     *
     * @template T
     *
     * @param  \Closure(): T  $decide
     * @return T
     */
    public function asIfOpen(\Closure $decide): mixed
    {
        $was = $this->asIfOpen;
        $this->asIfOpen = true;
        try {
            return $decide();
        } finally {
            $this->asIfOpen = $was;
        }
    }

    /** Whether guests are kept out of everything: AccessResolver asks. */
    public function keepsGuestsOut(): bool
    {
        return ! $this->asIfOpen && $this->closed();
    }

    /** @param array{line?: string, front?: string, elsewhere?: string} $with elsewhere: what happens to the copies on other networks, STAY or DELETE */
    public function set(string $state, array $with = []): void
    {
        $was = $this->settings->get(self::KEY);
        $was = is_array($was) ? $was : [];
        $elsewhere = $state === self::MEMBERS ? $with['elsewhere'] ?? $was['elsewhere'] ?? null : null;
        $elsewhere = $elsewhere === self::DELETE ? self::DELETE : self::STAY; // anything unclear leaves them there
        $same = ($was['state'] ?? null) === $state && ($was['elsewhere'] ?? self::STAY) === $elsewhere;
        $this->settings->set(self::KEY, ['elsewhere' => $elsewhere] + $with + ['state' => $state, 'line' => $this->line(), 'front' => $this->showsHome() ? 'home' : 'door',
            'since' => $same ? (int) ($was['since'] ?? 0) : now()->getTimestamp()]); // another line on the door doesn't start the ten minutes again
        if ($state === self::OPEN) {
            $before = $this->settings->get(self::APPROVAL_BEFORE);
            if (is_array($before) && isset($before['was'], $before['set']) && $this->settings->get('registration.approval', 'none') === $before['set']) {
                $this->settings->set('registration.approval', $before['was']);
            }
            $this->settings->forget(self::APPROVAL_BEFORE);
        }
        app(Renderer::class)->forget(); // built pages: what visitors saw isn't for them now, or is again
        if ($state === self::OPEN && ($was['state'] ?? self::OPEN) !== self::OPEN) {
            rescue(fn () => app(Menus::class)->refresh('tag', 'group', 'section')); // what 0.1.0-alpha.460 kept about visitors while it was closed was always no. A menu is never why a community doesn't open
        }
        if ($state !== self::OPEN && ($was['state'] ?? self::OPEN) === self::OPEN) {
            NewAddresses::start(); // pictures the web server hands out by itself
        }
        if ($state !== self::OPEN) {
            app(ShareImage::class)->forget(); // the one with the name on it: its address dies
        }
        if ($elsewhere === self::DELETE && ! $same) {
            TakeBack::dispatch()->delay(now()->addSeconds(self::GRACE + 5))->afterCommit();
        }
    }

    public function stayOutside(bool $outside): void
    {
        $this->outside = $outside;
    }

    public function outside(): bool
    {
        return $this->outside;
    }
}
