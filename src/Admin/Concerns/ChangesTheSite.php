<?php

namespace Forumwright\Admin\Concerns;

use Forumwright\Access\AuditLog;
use Forumwright\Models\User;

/** A page that changes how the whole site works. Filament asks again at every click, not only when the page opens. */
trait ChangesTheSite
{
    public static function canAccess(): bool
    {
        return auth()->user()?->can('settings.manage') ?? false;
    }

    /** A line in "Who did what": who changed it and that it changed, never what it says now (a key, CSS, a list of servers). */
    protected function wrote(string $action): void
    {
        $me = auth()->user();
        app(AuditLog::class)->record($me instanceof User ? $me : null, $action);
    }
}
