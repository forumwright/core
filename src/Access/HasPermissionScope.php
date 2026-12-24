<?php

namespace Forumwright\Access;

/** Something permissions can be changed inside (a group, later). */
interface HasPermissionScope
{
    /** e.g. 'group' */
    public function permissionScopeType(): string;

    public function permissionScopeId(): int;

    /** Shown in the access checker: "Marketplace". */
    public function permissionScopeLabel(): string;
}
