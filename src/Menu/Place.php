<?php

namespace Forumwright\Menu;

use Forumwright\Access\HasPermissionScope;

/** A tag, group or section by its number alone: enough to ask what its rules say, without loading it. */
final readonly class Place implements HasPermissionScope
{
    public function __construct(private string $kind, private int $id) {}

    public function permissionScopeType(): string
    {
        return $this->kind;
    }

    public function permissionScopeId(): int
    {
        return $this->id;
    }

    public function permissionScopeLabel(): string
    {
        return '';
    }
}
