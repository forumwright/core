<?php

namespace Forumwright\Mail;

use Forumwright\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Somebody said yes to them, or they paid, which is a yes. The sign-up form promises it (auth.join_approval). */
final class YoureIn extends Mailable implements AboutYou
{
    use Queueable;

    public function __construct(public readonly User $recipient) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('forumwright::auth.let_in_subject', ['site' => ConfirmNewEmail::site()]));
    }

    public function content(): Content
    {
        $site = ConfirmNewEmail::site();

        return Frame::people()->air()->heading((string) __('forumwright::auth.let_in_title', ['name' => $this->recipient->display_name]))
            ->text((string) __('forumwright::auth.let_in_body', ['site' => $site]))
            ->button((string) __('forumwright::auth.let_in_button', ['site' => $site]), route('forumwright.home'))
            ->small((string) __('forumwright::auth.let_in_foot', ['handle' => '@'.$this->recipient->handle]))
            ->why((string) __('forumwright::mail.why_account'))->content();
    }
}
