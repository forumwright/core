<?php

namespace Forumwright\Members\Gifts;

/** The kinds of things a member can be given, in the order they're offered. */
final class Gifts
{
    /** @var array<string, Gift> */
    private array $all = [];

    public function __construct(GroupGift $group, RoleGift $role)
    {
        $this->add($group);
        $this->add($role);
    }

    public function add(Gift $gift): void
    {
        $this->all[$gift->key()] = $gift;
    }

    /** Null for one whose extension is gone: whatever asks says so instead of failing. */
    public function get(?string $key): ?Gift
    {
        return $key === null ? null : ($this->all[$key] ?? null);
    }

    /** @return array<string, Gift> */
    public function all(): array
    {
        return $this->all;
    }
}
