<?php

namespace Forumwright\Mail;

use Forumwright\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Str;

/** To the old address: it was changed. The new one is mostly hidden: whoever reads the old mailbox now may not be the member. */
final class EmailChanged extends Mailable
{
    use Queueable;

    public function __construct(public readonly User $recipient) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('forumwright::members.email_changed_subject', ['site' => ConfirmNewEmail::site()]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'forumwright::mail.email-changed', with: [
            'name' => NewMessageNotice::plain($this->recipient->display_name), 'site' => NewMessageNotice::plain(ConfirmNewEmail::site()),
            'new' => ConfirmNewEmail::address(self::hidden($this->recipient->email)),
        ]);
    }

    public static function hidden(string $email): string
    {
        return mb_substr($email, 0, 1).'•••@'.Str::after($email, '@');
    }
}
