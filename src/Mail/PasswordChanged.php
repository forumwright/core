<?php

namespace Forumwright\Mail;

use Forumwright\Models\User;
use Forumwright\Passkeys\Passkeys;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** After every change of a password, with the way back in for someone who didn't change it. */
final class PasswordChanged extends Mailable implements AboutYou
{
    use Queueable;

    public function __construct(public readonly User $recipient) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('forumwright::members.password_changed_subject', ['site' => ConfirmNewEmail::site()]));
    }

    public function content(): Content
    {
        $site = ConfirmNewEmail::site();
        $passkeys = app(Passkeys::class)->of($this->recipient)->count();
        $frame = Frame::account()->heading((string) __('forumwright::members.password_changed_title'))
            ->preview((string) __('forumwright::mail.not_you_look'))
            ->text((string) __('forumwright::members.password_changed_body', ['name' => $this->recipient->display_name, 'site' => $site]));
        if ($passkeys > 0) {
            $frame->text((string) trans_choice('forumwright::passkeys.still', $passkeys, ['count' => $passkeys]))
                ->go((string) __('forumwright::passkeys.look'), route('forumwright.settings.two-factor'));
        }

        return $frame->text((string) __('forumwright::members.password_changed_not_you'))
            ->button((string) __('forumwright::members.password_changed_button'), route('password.request'))
            ->small((string) __('forumwright::members.password_changed_tell', ['site' => $site]))->content();
    }
}
