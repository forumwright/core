<?php

namespace Forumwright\Notifications;

use Forumwright\Models\User;
use Illuminate\Support\Collection;

/** The words of an extension's notifications (Extend\Notification), made when somebody looks, in their language, for all of a kind at once. */
interface Lines
{
    /**
     * Ask the database once for all of them. Decide here what $reader may see: one you leave out isn't shown or sent, and counts as read.
     *
     * @param  Collection<int, Told>  $told
     * @return array<int, Line> by the id of what was told
     */
    public function lines(Collection $told, User $reader): array;
}
