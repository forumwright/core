<?php

namespace Forumwright\Mail;

use Forumwright\Support\SiteAddress;
use Illuminate\Contracts\Mail\Mailable;
use Illuminate\Mail\Mailer;

/** Laravel's mailer. Links in an email are on the site's own address, also when the email is made during somebody's request. */
final class Letters extends Mailer
{
    /**
     * @param  Mailable|string|array<array-key, mixed>  $view
     * @param  array<string, mixed>  $data
     */
    public function send($view, array $data = [], $callback = null)
    {
        return SiteAddress::during(fn () => parent::send($view, $data, $callback));
    }

    /**
     * @param  Mailable|string|array<array-key, mixed>  $mailable
     * @param  array<string, mixed>  $data
     */
    public function sendNow($mailable, array $data = [], $callback = null)
    {
        return SiteAddress::during(fn () => parent::sendNow($mailable, $data, $callback));
    }
}
