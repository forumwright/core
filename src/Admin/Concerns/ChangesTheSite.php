<?php

namespace Forumwright\Admin\Concerns;

/** A page that changes how the whole site works. Filament asks again at every click, not only when the page opens. */
trait ChangesTheSite
{
    public static function canAccess(): bool
    {
        return auth()->user()?->can('settings.manage') ?? false;
    }
}
