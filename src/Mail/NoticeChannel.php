<?php

namespace Forumwright\Mail;

use Forumwright\Support\SiteAddress;
use Illuminate\Notifications\Channels\MailChannel;
use Illuminate\Notifications\Notification;

/** Laravel's own emails (a new password, confirm your address): their links are made before the mailer gets them. */
final class NoticeChannel extends MailChannel
{
    public function send($notifiable, Notification $notification)
    {
        return SiteAddress::during(fn () => parent::send($notifiable, $notification));
    }
}
