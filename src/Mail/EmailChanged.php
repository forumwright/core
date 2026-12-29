<?php

namespace Forumwright\Mail;

use Forumwright\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Str;

/** To the old address: it was changed. The new one is mostly hidden: whoever reads the old mailbox now may not be the member. */
final class EmailChanged extends Mailable implements AboutYou
{
    use Queueable;

    public function __construct(public readonly User $recipient) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('forumwright::members.email_changed_subject', ['site' => ConfirmNewEmail::site()]));
    }

    public function content(): Content
    {
        $site = ConfirmNewEmail::site();

        return Frame::account()->heading((string) __('forumwright::members.email_changed_title'))
            ->preview((string) __('forumwright::mail.not_you_look'))
            ->text((string) __('forumwright::members.email_changed_body', ['name' => $this->recipient->display_name, 'new' => self::hidden($this->recipient->email), 'site' => $site]))
            ->note((string) __('forumwright::mail.not_you'), (string) __('forumwright::mail.changed_not_you', ['site' => $site]))->content();
    }

    public static function hidden(string $email): string
    {
        return mb_substr($email, 0, 1).'•••@'.Str::after($email, '@');
    }
}
