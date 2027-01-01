<?php

namespace Forumwright\Access;

use Forumwright\Models\User;

/**
 * A member's other devices were signed out, by themself, by a new password or by the team. Whatever else would let somebody
 * who was in the account stay goes with them: listen here for it.
 */
final class SignedOutElsewhere
{
    public function __construct(public readonly User $user) {}
}
