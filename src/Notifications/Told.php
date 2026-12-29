<?php

namespace Forumwright\Notifications;

use Forumwright\Models\User;

/** One notification of an extension, as its Lines get it. */
final class Told
{
    /**
     * @param  string  $about  what you said it's about
     * @param  User|null  $by  who did it, the last one of several
     * @param  string  $names  "Aiko and 3 others", ready to use. Empty when nobody did it
     * @param  int  $count  how many people did it
     */
    public function __construct(public readonly int $id, public readonly string $about, public readonly ?User $by = null, public readonly string $names = '', public readonly int $count = 1) {}
}
