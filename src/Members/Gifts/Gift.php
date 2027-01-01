<?php

namespace Forumwright\Members\Gifts;

use Forumwright\Models\User;

/**
 * Something a member can be given by whatever sells or awards: a group, a role. An extension adds its own kind with
 * Gifts::add(). Someone picks it once, for people who come later, so every giving is checked again.
 */
abstract class Gift
{
    /** Saved with what gives it: never change it. An extension's begins with its own name ("badges:badge"). */
    abstract public function key(): string;

    /** As a choice under "What they get": "A group". */
    abstract public function name(): string;

    /** One sentence under the field, or null. */
    public function help(): ?string
    {
        return null;
    }

    /** @return array<int|string, string> what $by may choose from: its number => its name */
    abstract public function choices(User $by): array;

    /**
     * Give it now, in the name of whoever chose it. True when they have it because of this, false when they had it
     * already: then it isn't taken back either. Throws, with the reason in words, when it can't be given any more.
     */
    abstract public function give(User $to, string $what, User $by): bool;

    /** Take back what give() gave. Nothing happens when they don't have it. */
    abstract public function takeBack(User $from, string $what, ?User $by): void;

    /**
     * The number of the purchase it comes with ("You're number 17"), for a kind that shows it. Told after give(), also when they
     * had it already, and again when another purchase of theirs goes on giving it. Null: they have it without a purchase now.
     */
    public function number(User $of, string $what, ?int $number): void {}
}
