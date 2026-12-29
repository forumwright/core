<?php

namespace Forumwright\Mail;

use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** "Your community has moved here": a link to set a password (passwords can't move between platforms). */
final class ImportInvite extends Mailable implements AboutYou
{
    use Queueable;

    public function __construct(public readonly User $recipient, public readonly string $url) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('forumwright::members.invite_mail_subject', ['site' => $this->site()]));
    }

    public function content(): Content
    {
        return Frame::account()->heading((string) __('forumwright::members.invite_mail_title', ['site' => $this->site()]))
            ->preview((string) __('forumwright::mail.your_account_came'))
            ->text((string) __('forumwright::members.invite_mail_body', ['name' => $this->recipient->display_name, 'site' => $this->site()]))
            ->facts([[(string) __('forumwright::mail.your_handle'), '@'.$this->recipient->handle], [(string) __('forumwright::mail.your_email'), $this->recipient->email]])
            ->button((string) __('forumwright::members.invite_mail_button'), $this->url)
            ->small((string) __('forumwright::members.invite_mail_not_you'))->content();
    }

    private function site(): string
    {
        return (string) app(Settings::class)->get('site.name', config('app.name'));
    }
}
