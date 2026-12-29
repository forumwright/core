<?php

namespace Forumwright\Notifications;

use InvalidArgumentException;

/** The kinds of notifications that extensions bring (Extend\Notification), while they're on. Core's own are in Preferences. */
final class Kinds
{
    /** The extension's id, a dot and the kind's word. */
    public const LONGEST = 60;

    /** @var array<string, array{word: string, label: string, help: string, icon: string, color: string, email: bool, push: bool, soon: bool, lines: class-string<Lines>, owner: string}> */
    private array $all = [];

    /** @param array{word: string, label: string, help: string, icon: string, color: string, email: bool, push: bool, soon: bool, lines: class-string<Lines>} $kind */
    public function add(string $owner, array $kind): void
    {
        $name = $owner.'.'.$kind['word'];
        if (preg_match('/^[a-z0-9_-]+$/D', $kind['word']) !== 1 || strlen($name) > self::LONGEST) {
            throw new InvalidArgumentException("The notification \"{$name}\" needs a word in small letters, digits, dashes and underscores, and at most ".self::LONGEST.' characters with the extension\'s id.');
        }
        if (preg_match('/^#[0-9a-f]{6}$/iD', $kind['color']) !== 1) {
            throw new InvalidArgumentException("The color of the notification \"{$name}\" has to look like #a85b00.");
        }
        if (! is_subclass_of($kind['lines'], Lines::class)) {
            throw new InvalidArgumentException("The words of the notification \"{$name}\" come from a class that implements ".Lines::class.", and {$kind['lines']} doesn't.");
        }
        $this->all[$name] = $kind + ['owner' => $owner];
    }

    /** @return array<string, array{word: string, label: string, help: string, icon: string, color: string, email: bool, push: bool, soon: bool, lines: class-string<Lines>, owner: string}> */
    public function all(): array
    {
        return $this->all;
    }

    /** @return array{word: string, label: string, help: string, icon: string, color: string, email: bool, push: bool, soon: bool, lines: class-string<Lines>, owner: string}|null */
    public function get(string $kind): ?array
    {
        return $this->all[$kind] ?? null;
    }

    /** @return list<string> those that are emailed right away to everybody who wants them by email */
    public function soon(): array
    {
        return array_keys(array_filter($this->all, fn (array $k): bool => $k['soon']));
    }
}
