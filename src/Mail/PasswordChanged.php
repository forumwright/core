<?php

namespace Forumwright\Mail;

use Forumwright\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** After every change of a password, with the way back in for someone who didn't change it. */
final class PasswordChanged extends Mailable
{
    use Queueable;

    public function __construct(public readonly User $recipient) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('forumwright::members.password_changed_subject', ['site' => ConfirmNewEmail::site()]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'forumwright::mail.password-changed', with: [
            'name' => NewMessageNotice::plain($this->recipient->display_name), 'site' => NewMessageNotice::plain(ConfirmNewEmail::site()), 'url' => route('password.request'),
        ]);
    }
}
