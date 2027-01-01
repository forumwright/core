<?php

namespace Forumwright\Mail;

use Forumwright\Access\SecondStepTries;
use Forumwright\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Somebody had the right password and then the wrong code, several times. Nobody got in; the way to a new password. */
final class WrongCodes extends Mailable implements AboutYou
{
    use Queueable;

    public function __construct(public readonly User $recipient) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('forumwright::members.wrong_codes_subject', ['site' => ConfirmNewEmail::site()]));
    }

    public function content(): Content
    {
        $site = ConfirmNewEmail::site();

        return Frame::account()->heading((string) __('forumwright::members.wrong_codes_title'))
            ->preview((string) __('forumwright::mail.not_you_look'))
            ->text((string) trans_choice('forumwright::members.wrong_codes_body', SecondStepTries::TELL_AFTER, ['name' => $this->recipient->display_name, 'site' => $site, 'count' => SecondStepTries::TELL_AFTER]))
            ->text((string) __('forumwright::members.wrong_codes_not_you'))
            ->button((string) __('forumwright::members.password_changed_button'), route('password.request'))
            ->small((string) __('forumwright::members.password_changed_tell', ['site' => $site]))->content();
    }
}
