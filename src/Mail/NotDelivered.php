<?php

namespace Forumwright\Mail;

/**
 * An email never got there, and that's final: the mail server said so while we sent, or a report came later. Also for
 * addresses that aren't a member's. $gone: there's no such mailbox; otherwise only this one email was refused.
 */
final class NotDelivered
{
    public function __construct(public readonly string $email, public readonly bool $gone) {}
}
