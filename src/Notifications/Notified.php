<?php

namespace Forumwright\Notifications;

/** A member got a notification (new, or folded into an unread one about the same thing): Pro pushes it to devices. */
final class Notified
{
    public function __construct(public readonly int $userId, public readonly int $notificationId, public readonly string $kind) {}
}
